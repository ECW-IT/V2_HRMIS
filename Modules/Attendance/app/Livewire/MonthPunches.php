<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Attendance\Services\MonthPunchService;
use Modules\Attendance\Support\AttendanceNav;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;

class MonthPunches extends Component
{
    public string $mode = 'employee';

    public string $month = '';

    public string $date = '';

    public string $employeeNo = '';

    public string $departmentId = '';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public bool $loaded = false;

    public bool $locked = false;

    public string $dayHoliday = '';

    public string $bulkIn = '';

    public string $bulkOut = '';

    public string $notice = '';

    /** success | info | error */
    public string $noticeTone = 'info';

    public function mount(): void
    {
        $this->authorize('attendance.punch.view');
        $now = CarbonImmutable::now(config('app.timezone'));
        $this->month = $now->format('Y-m');
        $this->date = $now->toDateString();
    }

    public function render(): View
    {
        $this->authorize('attendance.punch.view');

        return view('attendance::livewire.month-punches', [
            'employeeOptions' => Employment::query()
                ->with('person:id,calling_name,name_with_initials')
                ->where('status', EmploymentStatus::ACTIVE)
                ->orderBy('employee_no')
                ->get(['id', 'person_id', 'employee_no'])
                ->map(fn (Employment $employee) => [
                    'id' => $employee->employee_no,
                    'label' => $employee->employee_no.' — '.($employee->person?->displayCallingName() ?? ''),
                ])
                ->all(),
            'departments' => OrgUnit::query()
                ->where('type', OrgUnitType::DEPARTMENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'canAdjust' => auth()->user()?->can('attendance.adjust') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Attendance',
            'title' => 'Month entry',
            'moduleNav' => AttendanceNav::items('month-punches'),
        ]);
    }

    public function loadMonth(MonthPunchService $months): void
    {
        $this->authorize('attendance.punch.view');
        $this->notice = '';
        $this->noticeTone = 'info';

        try {
            $result = $this->fetchRows($months);
        } catch (DomainException $e) {
            $this->rows = [];
            $this->loaded = false;
            $this->locked = false;
            $this->dayHoliday = '';
            $this->notice = $e->getMessage();
            $this->noticeTone = 'error';

            return;
        }

        $this->rows = $result['rows'];
        $this->locked = false;
        $this->dayHoliday = $result['holiday'] ?? '';
        $this->loaded = true;
    }

    #[On('day-after-punches-updated')]
    public function refreshAfterDayAfterUpdate(MonthPunchService $months): void
    {
        $this->authorize('attendance.punch.view');

        if ($this->loaded) {
            $this->loadMonth($months);
        }
    }

    public function applySameTimes(): void
    {
        $this->authorize('attendance.adjust');

        if (! $this->loaded || $this->locked) {
            return;
        }

        $in = trim($this->bulkIn);
        $out = trim($this->bulkOut);

        if ($in === '' && $out === '') {
            $this->notice = 'Enter an in or out time to apply.';
            $this->noticeTone = 'error';

            return;
        }

        foreach ($this->rows as $index => $row) {
            if (($row['enrolment_missing'] ?? false) === true) {
                continue;
            }

            $days = $this->rows[$index]['days'] ?? [];
            foreach ($days as $dayIndex => $day) {
                if ($in !== '') {
                    $this->rows[$index]['days'][$dayIndex]['in'] = $in;
                }

                if ($out !== '') {
                    $this->rows[$index]['days'][$dayIndex]['out'] = $out;
                }
            }
        }

        $this->notice = 'Same times applied to the loaded rows. Click Save to submit for approval.';
        $this->noticeTone = 'success';
    }

    public function saveMonth(MonthPunchService $months): void
    {
        $this->authorize('attendance.adjust');

        try {
            $this->notice = $months->save($this->month, $this->rows, $this->user());
            $this->noticeTone = 'success';
            $result = $this->fetchRows($months);
            $this->rows = $result['rows'];
            $this->locked = $result['locked'];
            $this->dayHoliday = $result['holiday'] ?? '';
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
            $this->noticeTone = 'error';
        }
    }

    /**
     * @return array{locked: bool, rows: list<array<string, mixed>>, holiday?: string}
     */
    private function fetchRows(MonthPunchService $months): array
    {
        if ($this->mode === 'day') {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', trim($this->date), config('app.timezone'));
            if ($day !== false) {
                $this->month = $day->format('Y-m');
            }

            return $months->loadDay(
                $this->date,
                $this->departmentId !== '' ? (int) $this->departmentId : null,
            );
        }

        return $months->load(
            $this->mode,
            $this->month,
            $this->employeeNo,
            $this->departmentId !== '' ? (int) $this->departmentId : null,
        );
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
