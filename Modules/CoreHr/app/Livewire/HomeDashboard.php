<?php

namespace Modules\CoreHr\Livewire;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Exports\HrReportExport;
use Modules\CoreHr\Services\HomeDashboardService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomeDashboard extends Component
{
    public bool $showDetails = false;

    public string $detailKey = '';

    public string $detailTitle = '';

    /** @var list<array{employee_no: string, name: string, department: string}> */
    public array $detailPeople = [];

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

        $this->detailKey = $key;
        $this->detailTitle = $titles[$key];
        $this->detailPeople = $block['people'];
        $this->showDetails = true;
    }

    public function closeDetails(): void
    {
        $this->showDetails = false;
        $this->detailKey = '';
        $this->detailTitle = '';
        $this->detailPeople = [];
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
            ],
            $this->detailPeople,
        );

        return Excel::download(
            new HrReportExport($this->detailTitle, ['Emp no.', 'Name', 'Department'], $rows),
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

    public function render(HomeDashboardService $dashboard): View
    {
        $this->authorize('employee.view');

        $includeAttendance = auth()->user()?->can('timecard.view') ?? false;

        return view('corehr::livewire.home-dashboard', [
            'metrics' => $dashboard->summary($includeAttendance),
        ]);
    }
}
