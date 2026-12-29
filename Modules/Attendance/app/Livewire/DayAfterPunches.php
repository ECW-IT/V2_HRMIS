<?php

namespace Modules\Attendance\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Attendance\Enums\AdjustmentStatus;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Services\AdjustmentService;
use Modules\Attendance\Services\DayAfterPunchService;

class DayAfterPunches extends Component
{
    public bool $open = false;

    public string $date = '';

    public string $until = '06:00';

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<int|string> */
    public array $selected = [];

    #[Locked]
    public string $foundDate = '';

    #[Locked]
    public string $foundUntil = '';

    public string $notice = '';

    /** @var list<string> */
    public array $errorsList = [];

    public function mount(): void
    {
        $this->date = CarbonImmutable::now(config('app.timezone'))->toDateString();
    }

    public function openDialog(): void
    {
        $this->checkAccess();
        $this->open = true;
        $this->notice = '';
        $this->errorsList = [];
    }

    public function closeDialog(): void
    {
        $this->open = false;
        $this->selected = [];
    }

    public function find(DayAfterPunchService $service): void
    {
        $this->checkAccess();
        $this->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/'],
        ], [], ['until' => 'time range']);

        if (substr($this->until, 0, 5) >= '12:00') {
            $this->addError('until', 'Choose a morning time before 12:00.');

            return;
        }

        $this->foundDate = $this->date;
        $this->foundUntil = substr($this->until, 0, 5);
        $this->notice = '';
        $this->errorsList = [];
        $this->refreshRows($service);
    }

    public function selectAll(): void
    {
        $this->checkAccess();
        $available = [];
        foreach ($this->rows as $row) {
            if ($row['selectable']) {
                $available[] = (string) $row['punch_id'];
            }
        }

        $current = array_map('strval', $this->selected);
        sort($current);
        $sorted = $available;
        sort($sorted);

        $this->selected = $current === $sorted ? [] : $available;
    }

    public function update(AdjustmentService $adjustments, DayAfterPunchService $service): void
    {
        $this->checkAccess();
        $this->notice = '';
        $this->errorsList = [];

        $selected = array_map('intval', $this->selected);
        $moves = [];
        foreach ($this->rows as $row) {
            if (in_array((int) $row['punch_id'], $selected, true)) {
                $moves[] = [
                    'punch_id' => (int) $row['punch_id'],
                    'target_date' => (string) $row['target_date'],
                ];
            }
        }

        if ($moves === []) {
            $this->errorsList = ['Select at least one punch.'];

            return;
        }

        $result = $adjustments->movePunches($moves, $this->currentUser());
        $messages = [];
        if ($result['moved'] > 0) {
            $messages[] = $result['moved'].' '.($result['moved'] === 1 ? 'punch' : 'punches').' moved to the previous work day.';
        }
        if ($result['pending'] > 0) {
            $messages[] = $result['pending'].' '.($result['pending'] === 1 ? 'move' : 'moves').' submitted for approval.';
        }
        $this->notice = implode(' ', $messages);
        $this->errorsList = $result['errors'];

        $this->refreshRows($service);
        $this->dispatch('day-after-punches-updated');
    }

    public function undo(int $adjustmentId, AdjustmentService $adjustments, DayAfterPunchService $service): void
    {
        $this->checkAccess();
        $this->notice = '';
        $this->errorsList = [];

        try {
            $adjustment = AttendanceAdjustment::query()->findOrFail($adjustmentId);
            $result = $adjustments->undoMove($adjustment, $this->currentUser());

            if ($result->type === AdjustmentType::UNDO_MOVE && $result->status === AdjustmentStatus::PENDING) {
                $this->notice = 'Undo submitted for approval.';
            } else {
                $this->notice = 'Move cancelled.';
            }
        } catch (DomainException $e) {
            $this->errorsList = [$e->getMessage()];
        } catch (AuthorizationException) {
            $this->errorsList = ['You are not allowed to undo this move.'];
        }

        $this->refreshRows($service);
        $this->dispatch('day-after-punches-updated');
    }

    public function render(): View
    {
        return view('attendance::livewire.day-after-punches');
    }

    private function refreshRows(DayAfterPunchService $service): void
    {
        $this->selected = [];
        $this->rows = $this->foundDate !== ''
            ? $service->find($this->foundDate, $this->foundUntil, $this->currentUser())
            : [];
    }

    private function checkAccess(): void
    {
        $this->authorize('attendance.punch.view');
        $this->authorize('attendance.adjust');
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
