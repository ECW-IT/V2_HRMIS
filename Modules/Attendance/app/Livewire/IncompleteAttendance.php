<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Services\IncompleteAttendanceService;
use Modules\Attendance\Support\AttendanceNav;

class IncompleteAttendance extends Component
{
    public string $from = '';

    public string $to = '';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<string> */
    public array $selected = [];

    public string $notice = '';

    /** success | info | error */
    public string $noticeTone = 'info';

    public function mount(IncompleteAttendanceService $incomplete): void
    {
        $this->authorize('timecard.view');
        $yesterday = $incomplete->previousDate();
        $this->from = $yesterday;
        $this->to = $yesterday;
        $this->loadRows($incomplete);
    }

    public function render(): View
    {
        $this->authorize('timecard.view');

        $visibleKeys = $this->visibleRowKeys();

        return view('attendance::livewire.incomplete-attendance', [
            'canAdjust' => auth()->user()?->can('attendance.adjust') ?? false,
            'allSelected' => $this->allVisibleSelected($visibleKeys),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Attendance',
            'title' => 'Incomplete attendance',
            'moduleNav' => AttendanceNav::items('incomplete'),
        ]);
    }

    public function applyFilters(IncompleteAttendanceService $incomplete): void
    {
        $this->authorize('timecard.view');
        $this->notice = '';
        $this->noticeTone = 'info';
        $this->selected = [];
        $this->loadRows($incomplete);
    }

    public function toggleAll(): void
    {
        $this->authorize('attendance.adjust');
        $visibleKeys = $this->visibleRowKeys();
        $this->selected = $this->allVisibleSelected($visibleKeys) ? [] : $visibleKeys;
    }

    public function save(IncompleteAttendanceService $incomplete): void
    {
        $this->authorize('attendance.adjust');

        $chosen = $this->selectedRows();
        if ($chosen === []) {
            $this->notice = 'Select one or more rows.';
            $this->noticeTone = 'error';

            return;
        }

        try {
            $this->notice = $incomplete->save($chosen, $this->user());
            $this->noticeTone = preg_match('/\d{4}-\d{2}-\d{2}:/', $this->notice) === 1 ? 'error' : 'success';
            $this->selected = [];
            $this->loadRows($incomplete);
        } catch (DomainException $e) {
            $this->notice = $e->getMessage();
            $this->noticeTone = 'error';
        }
    }

    private function loadRows(IncompleteAttendanceService $incomplete): void
    {
        try {
            [$this->from, $this->to] = $incomplete->safeRange($this->from, $this->to);
            $this->rows = $incomplete->list($this->from, $this->to);
        } catch (DomainException $e) {
            $this->rows = [];
            $this->notice = $e->getMessage();
            $this->noticeTone = 'error';
        }
    }

    /** @return list<array<string, mixed>> */
    private function selectedRows(): array
    {
        $selected = array_map('strval', $this->selected);
        $chosen = [];

        foreach ($this->rows as $row) {
            if (in_array($this->rowKey($row), $selected, true)) {
                $chosen[] = $row;
            }
        }

        return $chosen;
    }

    /** @return list<string> */
    private function visibleRowKeys(): array
    {
        return array_map(fn (array $row): string => $this->rowKey($row), $this->rows);
    }

    /** @param  list<string>  $visibleKeys */
    private function allVisibleSelected(array $visibleKeys): bool
    {
        return $visibleKeys !== [] && array_diff($visibleKeys, array_map('strval', $this->selected)) === [];
    }

    /** @param  array<string, mixed>  $row */
    private function rowKey(array $row): string
    {
        return $row['employment_id'].'|'.$row['date'];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
