<?php

namespace Modules\CoreHr\Livewire;

use App\Support\Company\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Enums\PunchResolution;
use Modules\Attendance\Models\Punch;
use Modules\Attendance\Timecards\WorkDate;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Exports\HrReportExport;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Services\BirthdayWishImageService;
use Modules\CoreHr\Services\HomeDashboardService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomeDashboard extends Component
{
    public bool $showDetails = false;

    public string $detailKey = '';

    public string $detailTitle = '';

    /** @var list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}> */
    public array $detailPeople = [];

    /** @var list<array{label: string, count: int, pct: float}> */
    public array $deptCounts = [];

    public bool $showPeopleList = false;

    public bool $showAbsentModal = false;

    public string $absentModalTitle = '';

    /** @var list<array{employment_id: int, employee_no: string, name: string}> */
    public array $absentModalPeople = [];

    /** @return array<string, string> */
    private function titles(): array
    {
        return [
            'total_employees' => 'Total employees',
            'today_present' => 'Today present',
            'today_leave' => 'Today leave',
            'today_absent' => 'Today absent',
            'today_late' => 'Today late',
            'today_birthdays' => 'Today birthdays',
            'tomorrow_birthdays' => 'Tomorrow birthdays',
            'three_month' => '3 months completed',
            'six_month' => '6 months confirmation due',
        ];
    }

    public function openDetails(string $key, HomeDashboardService $dashboard): void
    {
        $this->authorize('employee.view');

        $titles = $this->titles();
        if (! isset($titles[$key])) {
            return;
        }

        $includeAttendance = auth()->user()?->can('timecard.view') ?? false;
        $metrics = $dashboard->summary($includeAttendance);
        $block = $metrics[$key] ?? null;

        if ($block === null) {
            return;
        }

        if ($key === 'total_employees') {
            $this->detailKey = $key;
            $this->detailTitle = $titles[$key];
            $this->detailPeople = [];
            $this->deptCounts = $this->departmentCounts($block['people']);
            $this->showDetails = false;
            $this->showPeopleList = false;

            return;
        }

        if ($key === 'today_absent') {
            $this->detailKey = $key;
            $this->detailTitle = $titles[$key];
            $this->detailPeople = $block['people'];
            $this->deptCounts = $this->subsectionAttendanceBreakdown(
                $metrics['today_absent']['people'] ?? [],
                $metrics['today_present']['people'] ?? [],
            );
            $this->showDetails = true;
            $this->showPeopleList = true;

            return;
        }

        $this->detailKey = $key;
        $this->detailTitle = $titles[$key];
        $this->detailPeople = $block['people'];
        $this->showDetails = true;
        $this->showPeopleList = true;
        $this->deptCounts = [];
    }

    public function showDetailedReport(): void
    {
        $this->showPeopleList = true;
    }

    public function closeDetails(): void
    {
        $this->showDetails = false;
        $this->detailKey = '';
        $this->detailTitle = '';
        $this->detailPeople = [];
        $this->deptCounts = [];
        $this->showPeopleList = false;
        $this->closeAbsentModal();
    }

    public function openAbsentPeople(string $department, string $section, string $subsection): void
    {
        $this->authorize('employee.view');
        abort_unless($this->detailKey === 'today_absent', 404);

        $department = trim($department);
        $section = trim($section);
        $subsection = trim($subsection);

        $people = array_values(array_filter(
            $this->detailPeople,
            function (array $person) use ($department, $section, $subsection): bool {
                return trim((string) ($person['department'] ?? '')) === $department
                    && trim((string) ($person['section'] ?? '')) === $section
                    && trim((string) ($person['subsection'] ?? '')) === $subsection;
            },
        ));

        $label = $subsection !== ''
            ? $subsection
            : ($section !== '' ? $section : ($department !== '' ? $department : 'Unassigned'));

        $this->absentModalTitle = 'Absent — '.$label;
        $this->absentModalPeople = array_map(
            fn (array $person): array => [
                'employment_id' => (int) $person['employment_id'],
                'employee_no' => (string) $person['employee_no'],
                'name' => (string) ($person['name'] ?? ''),
            ],
            $people,
        );
        $this->showAbsentModal = true;
    }

    public function closeAbsentModal(): void
    {
        $this->showAbsentModal = false;
        $this->absentModalTitle = '';
        $this->absentModalPeople = [];
    }

    /**
     * @param  list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>  $people
     * @return list<array{label: string, count: int, pct: float, department?: string, section?: string, subsection?: string}>
     */
    private function departmentCounts(array $people): array
    {
        $counts = [];
        foreach ($people as $person) {
            $label = $person['department'] !== '' ? $person['department'] : 'Unassigned';
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }
        arsort($counts);
        $total = max(1, array_sum($counts));

        $rows = [];
        foreach ($counts as $label => $count) {
            $rows[] = [
                'label' => $label,
                'count' => $count,
                'pct' => round(($count / $total) * 100, 1),
            ];
        }

        return $rows;
    }

    /**
     * All company subsections with today's present and absent counts.
     *
     * @param  list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>  $absentPeople
     * @param  list<array{employment_id: int, person_id: int, employee_no: string, name: string, department: string, section: string, subsection: string, photo_path: string|null}>  $presentPeople
     * @return list<array{label: string, count: int, pct: float, department: string, section: string, subsection: string, present: int, absent: int}>
     */
    private function subsectionAttendanceBreakdown(array $absentPeople, array $presentPeople): array
    {
        $companyIds = CompanyContext::id() !== null
            ? [(int) CompanyContext::id()]
            : CompanyContext::permittedIds();

        $buckets = [];
        $subsections = OrgUnit::query()
            ->whereIn('company_id', $companyIds)
            ->where('type', OrgUnitType::SUBSECTION)
            ->where('is_active', true)
            ->with(['parent.parent'])
            ->orderBy('name')
            ->get();

        foreach ($subsections as $unit) {
            $section = $unit->parent;
            $department = $section?->parent;
            $deptName = trim((string) ($department?->name ?? ''));
            $sectionName = trim((string) ($section?->name ?? ''));
            $subName = trim((string) $unit->name);
            $key = mb_strtolower($deptName.'|'.$sectionName.'|'.$subName);

            $buckets[$key] = [
                'label' => $subName !== '' ? $subName : 'Unassigned',
                'department' => $deptName,
                'section' => $sectionName,
                'subsection' => $subName,
                'present' => 0,
                'absent' => 0,
            ];
        }

        $tally = function (array $people, string $field) use (&$buckets): void {
            foreach ($people as $person) {
                $department = trim((string) ($person['department'] ?? ''));
                $section = trim((string) ($person['section'] ?? ''));
                $subsection = trim((string) ($person['subsection'] ?? ''));
                $key = mb_strtolower($department.'|'.$section.'|'.$subsection);

                if (! isset($buckets[$key])) {
                    $label = $subsection !== ''
                        ? $subsection
                        : ($section !== '' ? $section : ($department !== '' ? $department : 'Unassigned'));

                    $buckets[$key] = [
                        'label' => $label,
                        'department' => $department,
                        'section' => $section,
                        'subsection' => $subsection,
                        'present' => 0,
                        'absent' => 0,
                    ];
                }

                $buckets[$key][$field]++;
            }
        };

        $tally($absentPeople, 'absent');
        $tally($presentPeople, 'present');

        uasort($buckets, function (array $a, array $b): int {
            $aHead = max(1, $a['present'] + $a['absent']);
            $bHead = max(1, $b['present'] + $b['absent']);
            $aRate = $a['absent'] / $aHead;
            $bRate = $b['absent'] / $bHead;

            $byRate = $bRate <=> $aRate;
            if ($byRate !== 0) {
                return $byRate;
            }

            $byAbsent = $b['absent'] <=> $a['absent'];
            if ($byAbsent !== 0) {
                return $byAbsent;
            }

            return strcasecmp($a['label'], $b['label']);
        });

        $absentTotal = max(1, array_sum(array_column($buckets, 'absent')));

        $rows = [];
        foreach ($buckets as $bucket) {
            $headcount = max(1, $bucket['present'] + $bucket['absent']);
            $rows[] = [
                'label' => $bucket['label'],
                'department' => $bucket['department'],
                'section' => $bucket['section'],
                'subsection' => $bucket['subsection'],
                'present' => $bucket['present'],
                'absent' => $bucket['absent'],
                'count' => $bucket['absent'],
                'rate' => round(($bucket['absent'] / $headcount) * 100, 1),
                'pct' => round(($bucket['absent'] / $absentTotal) * 100, 1),
            ];
        }

        return $rows;
    }

    /**
     * Present / absent counts for Mon–Sun of the current week.
     *
     * @return list<array{label: string, present: int|null, absent: int|null}>
     */
    private function weeklyAttendance(bool $includeAttendance): array
    {
        $tz = config('app.timezone');
        $monday = CarbonImmutable::now($tz)->startOfWeek(CarbonImmutable::MONDAY);
        $labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $companyIds = CompanyContext::id() !== null
            ? [CompanyContext::id()]
            : CompanyContext::permittedIds();
        $rows = [];

        for ($i = 0; $i < 7; $i++) {
            $day = $monday->addDays($i);
            $present = null;
            $absent = null;

            if ($includeAttendance) {
                $date = $day->toDateString();
                [$from, $to] = WorkDate::window($date);

                $roster = Employment::query()
                    ->whereIn('company_id', $companyIds)
                    ->where('status', EmploymentStatus::ACTIVE)
                    ->whereDate('hire_date', '<=', $date)
                    ->where(function ($q) use ($date): void {
                        $q->whereNull('exit_date')->orWhereDate('exit_date', '>', $date);
                    })
                    ->count();

                $present = Punch::query()
                    ->where('resolution', PunchResolution::RESOLVED)
                    ->where('punched_at', '>=', $from)
                    ->where('punched_at', '<', $to)
                    ->whereHas('employment', fn ($q) => $q->whereIn('company_id', $companyIds))
                    ->selectRaw('employment_id, COUNT(*) as punch_count')
                    ->groupBy('employment_id')
                    ->havingRaw('COUNT(*) >= 2')
                    ->pluck('employment_id')
                    ->count();

                $absent = max(0, $roster - $present);
            }

            $rows[] = [
                'label' => $labels[$i],
                'present' => $present,
                'absent' => $absent,
            ];
        }

        return $rows;
    }

    public function downloadExcel(): BinaryFileResponse
    {
        $this->authorize('employee.view');
        abort_unless($this->showDetails && $this->detailKey !== '', 404);

        $rows = array_map(
            fn (array $person): array => [
                $person['employee_no'],
                $person['name'],
                $person['department'],
                $person['section'] ?? '',
                $person['subsection'] ?? '',
            ],
            $this->detailPeople,
        );

        return Excel::download(
            new HrReportExport($this->detailTitle, ['Emp no.', 'Name', 'Department', 'Section', 'Subsection'], $rows),
            'home-'.Str::slug($this->detailTitle).'.xlsx',
        );
    }

    public function downloadPdf(): StreamedResponse
    {
        $this->authorize('employee.view');
        abort_unless($this->showDetails && $this->detailKey !== '', 404);

        $pdf = Pdf::loadView('corehr::pdf.home-dashboard-details', [
            'title' => $this->detailTitle,
            'people' => $this->detailPeople,
        ])->setPaper('a4');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'home-'.Str::slug($this->detailTitle).'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function downloadBirthdayWish(
        int $employmentId,
        string $template = BirthdayWishImageService::DEFAULT_TEMPLATE,
    ): StreamedResponse {
        $this->authorize('employee.view');
        abort_unless($this->showDetails && $this->detailKey === 'today_birthdays', 404);

        $wishes = app(BirthdayWishImageService::class);
        abort_unless(array_key_exists($template, $wishes->templates()), 404);

        $companyIds = CompanyContext::id() !== null
            ? [CompanyContext::id()]
            : CompanyContext::permittedIds();

        $employment = Employment::query()
            ->whereKey($employmentId)
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->with('person')
            ->firstOrFail();

        $png = $wishes->render($employment, $template);
        $filename = 'birthday-wish-'.$template.'-'.Str::slug((string) $employment->employee_no).'.png';

        return response()->streamDownload(
            function () use ($png): void {
                echo $png;
            },
            $filename,
            ['Content-Type' => 'image/png'],
        );
    }

    public function render(HomeDashboardService $dashboard, BirthdayWishImageService $wishes): View
    {
        $this->authorize('employee.view');

        $includeAttendance = auth()->user()?->can('timecard.view') ?? false;

        $metrics = $dashboard->summary($includeAttendance);
        $hour = (int) now(config('app.timezone'))->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

        return view('corehr::livewire.home-dashboard', [
            'metrics' => $metrics,
            'overviewDepts' => $this->departmentCounts($metrics['total_employees']['people'] ?? []),
            'birthdayTemplates' => $wishes->templates(),
            'greeting' => $greeting,
            'userName' => (string) (auth()->user()?->name ?? ''),
            'canOpenEmployees' => auth()->user()?->can('employee.view') ?? false,
        ]);
    }
}
