<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Models\Timecard;
use Modules\Attendance\Services\LateWaiverService;
use Modules\Attendance\Services\SummaryService;
use Modules\Attendance\Support\AttendanceNav;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;

class LateReview extends Component
{
    public ?int $periodId = null;

    public string $search = '';

    public string $reason = '';

    public ?int $activeId = null;

    public ?int $expandedEmploymentId = null;

    public string $error = '';

    public string $notice = '';

    public function mount(): void
    {
        $this->authorize('timecard.view');
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $this->periodId = PayPeriod::query()
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderBy('id')
            ->value('id');
    }

    public function updatedPeriodId(): void
    {
        $this->closeDetails();
    }

    public function updatedSearch(): void
    {
        $this->closeDetails();
    }

    public function openDetails(int $employmentId): void
    {
        $this->authorize('timecard.view');
        $this->expandedEmploymentId = $employmentId;
        $this->activeId = null;
        $this->reason = '';
        $this->error = '';
    }

    public function closeDetails(): void
    {
        $this->expandedEmploymentId = null;
        $this->activeId = null;
        $this->reason = '';
        $this->error = '';
    }

    public function openWaive(int $timecardId): void
    {
        $this->authorize('late.waive');
        $this->activeId = $timecardId;
        $this->reason = '';
        $this->error = '';
    }

    public function closeWaive(): void
    {
        $this->activeId = null;
        $this->reason = '';
        $this->error = '';
    }

    public function saveWaive(): void
    {
        $this->authorize('late.waive');

        try {
            $card = Timecard::query()->findOrFail($this->activeId);
            app(LateWaiverService::class)->waive($card, $this->user(), $this->reason);
            $this->activeId = null;
            $this->notice = 'Late minutes waived.';
        } catch (DomainException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(): View
    {
        $this->authorize('timecard.view');
        $period = $this->periodId ? PayPeriod::query()->find($this->periodId) : null;

        return view('attendance::livewire.late-review', [
            'periods' => PayPeriod::query()->orderByDesc('year')->orderByDesc('month')->get(),
            'period' => $period,
            'periodLabel' => $period === null
                ? ''
                : sprintf('%04d-%02d', $period->year, $period->month),
            'groups' => $period === null ? [] : $this->groups($period),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Time',
            'title' => 'Late review',
            'moduleNav' => AttendanceNav::items('late'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function groups(PayPeriod $period): array
    {
        $cards = Timecard::query()
            ->with('employment.person')
            ->where('pay_period_id', $period->id)
            ->where(function ($query) {
                $query->where('late_in_minutes', '>', 0)
                    ->orWhere('early_out_minutes', '>', 0)
                    ->orWhere('late_waived', true);
            });

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $cards->whereHas('employment', function (Builder $employment) use ($like): void {
                $employment->where('employee_no', 'like', $like)
                    ->orWhereHas('person', fn (Builder $person) => $person
                        ->where('calling_name', 'like', $like)
                        ->orWhere('name_with_initials', 'like', $like));
            });
        }

        $cards = $cards
            ->orderBy('employment_id')
            ->orderBy('work_date')
            ->get()
            ->groupBy('employment_id');

        $summaries = app(SummaryService::class);
        $groups = [];

        foreach ($cards as $employmentId => $rows) {
            $employment = $rows->first()?->employment ?? Employment::query()->find($employmentId);
            if ($employment === null) {
                continue;
            }

            try {
                $chargeable = $summaries->current($employment, $period)->lateMinutesChargeable;
            } catch (DomainException) {
                $chargeable = 0;
            }

            $groups[] = [
                'employment' => $employment,
                'employment_id' => (int) $employment->id,
                'name' => (string) ($employment->person?->displayCallingName() ?? ''),
                'employee_no' => (string) $employment->employee_no,
                'late_count' => (int) $rows->sum(
                    fn ($row): int => (int) $row->late_in_minutes + (int) $row->early_out_minutes
                ),
                'chargeable' => $chargeable,
                'rows' => $rows,
            ];
        }

        return $groups;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
