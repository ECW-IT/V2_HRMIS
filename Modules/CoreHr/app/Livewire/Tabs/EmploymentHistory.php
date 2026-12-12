<?php

namespace Modules\CoreHr\Livewire\Tabs;

use App\Models\AuditLog;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\CoreHr\Enums\EventType;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\EmployeeBankAccount;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\EmploymentEvent;
use Modules\CoreHr\Models\Person;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;

class EmploymentHistory extends Component
{
    private const FIELD_LABELS = [
        'org_unit_id' => 'Department / section',
        'designation_id' => 'Designation',
        'location_id' => 'Location',
        'manager_employment_id' => 'Reports to',
    ];

    public Employment $employment;

    public function mount(Employment $employment): void
    {
        $this->employment = $employment;
    }

    public function render(): View
    {
        $this->authorize('employee.view');

        $events = $this->employment->events()
            ->with(['creator', 'approvalRequest.requester', 'relatedEmployment'])
            ->get();

        $assignments = $this->employment->assignments()
            ->with(['orgUnit.parent', 'designation', 'location', 'manager.person'])
            ->orderByDesc('effective_from')
            ->get();

        $names = $this->nameLookups($events);
        $changes = $this->eventChanges($events, $assignments, $names)
            ->concat($this->auditChanges())
            ->sort(fn (array $a, array $b) => [$b['effective_date'], $b['order']] <=> [$a['effective_date'], $a['order']])
            ->values();

        return view('corehr::livewire.tabs.employment-history', [
            'changes' => $changes,
        ]);
    }

    /**
     * @param  Collection<int, EmploymentEvent>  $events
     * @return array<string, array<int, string>>
     */
    private function nameLookups(Collection $events): array
    {
        $ids = [];
        foreach ($events as $event) {
            foreach (['from', 'to'] as $side) {
                foreach ((array) ($event->details[$side] ?? []) as $field => $value) {
                    if ($value !== null && isset(self::FIELD_LABELS[$field])) {
                        $ids[$field][] = (int) $value;
                    }
                }
            }
        }

        $lookup = fn (string $field, string $model, string $column = 'name') => isset($ids[$field])
            ? $model::query()->whereIn('id', array_unique($ids[$field]))->pluck($column, 'id')->all()
            : [];

        return [
            'org_unit_id' => $lookup('org_unit_id', OrgUnit::class),
            'designation_id' => $lookup('designation_id', Designation::class),
            'location_id' => $lookup('location_id', Location::class),
            'manager_employment_id' => $lookup('manager_employment_id', Employment::class, 'employee_no'),
        ];
    }

    /**
     * @param  Collection<int, EmploymentEvent>  $events
     * @param  Collection<int, Assignment>  $assignments
     * @param  array<string, array<int, string>>  $names
     * @return Collection<int, array{effective_date: string, order: int, change: string, field: string, old_value: string, new_value: string, who: string}>
     */
    private function eventChanges(Collection $events, Collection $assignments, array $names): Collection
    {
        $rows = collect();

        foreach ($events as $event) {
            $change = $this->eventTitle($event->type);
            $who = $event->creator?->name ?? $event->approvalRequest?->requester?->name ?? '—';
            $date = $event->event_date->toDateString();
            $order = (int) $event->id;

            if ($event->type === EventType::ASSIGNMENT_CHANGE) {
                $from = (array) ($event->details['from'] ?? []);
                $to = (array) ($event->details['to'] ?? []);
                $reason = $assignments->first(
                    fn (Assignment $a) => $a->effective_from->toDateString() === $date
                )?->change_reason;

                foreach (self::FIELD_LABELS as $field => $label) {
                    if (! array_key_exists($field, $to)) {
                        continue;
                    }
                    $old = isset($from[$field]) ? ($names[$field][(int) $from[$field]] ?? '#'.$from[$field]) : '—';
                    $new = isset($to[$field]) ? ($names[$field][(int) $to[$field]] ?? '#'.$to[$field]) : '—';
                    $rows->push([
                        'effective_date' => $date,
                        'order' => $order,
                        'change' => $reason ? $change.' — '.$reason : $change,
                        'field' => $label,
                        'old_value' => (string) $old,
                        'new_value' => (string) $new,
                        'who' => $who,
                    ]);
                }

                continue;
            }

            $detail = $this->eventDetail($event);
            $rows->push([
                'effective_date' => $date,
                'order' => $order,
                'change' => $change,
                'field' => $change,
                'old_value' => '—',
                'new_value' => $detail !== '' ? $detail : '—',
                'who' => $who,
            ]);
        }

        return $rows;
    }

    /**
     * Profile field updates from the audit trail (person, employment, bank).
     *
     * @return Collection<int, array{effective_date: string, order: int, change: string, field: string, old_value: string, new_value: string, who: string}>
     */
    private function auditChanges(): Collection
    {
        $accountIds = EmployeeBankAccount::query()->where('employment_id', $this->employment->id)->pluck('id')->all();

        $logs = AuditLog::query()
            ->with('user')
            ->where('event', 'UPDATED')
            ->where(function ($query) use ($accountIds) {
                $query->where(fn ($q) => $q->where('auditable_type', Employment::class)->where('auditable_id', $this->employment->id))
                    ->orWhere(fn ($q) => $q->where('auditable_type', Person::class)->where('auditable_id', $this->employment->person_id));

                if ($accountIds !== []) {
                    $query->orWhere(fn ($q) => $q->where('auditable_type', EmployeeBankAccount::class)->whereIn('auditable_id', $accountIds));
                }
            })
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $rows = collect();

        foreach ($logs as $log) {
            $keys = array_unique(array_merge(
                array_keys($log->old_values ?? []),
                array_keys($log->new_values ?? []),
            ));
            sort($keys);

            $source = class_basename((string) $log->auditable_type);
            $date = $log->created_at?->timezone(config('app.timezone'))->toDateString() ?? '—';
            $who = $log->user?->name ?? 'System';

            foreach ($keys as $key) {
                if (in_array($key, ['updated_at', 'created_at'], true)) {
                    continue;
                }

                $rows->push([
                    'effective_date' => $date,
                    'order' => (int) $log->id,
                    'change' => $source.' update',
                    'field' => $this->humanField((string) $key),
                    'old_value' => $this->formatAuditValue($log->old_values[$key] ?? null),
                    'new_value' => $this->formatAuditValue($log->new_values[$key] ?? null),
                    'who' => $who,
                ]);
            }
        }

        return $rows;
    }

    private function humanField(string $key): string
    {
        return self::FIELD_LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '—';
        }

        return (string) $value;
    }

    private function eventTitle(EventType $type): string
    {
        return match ($type) {
            EventType::HIRE => 'Hire',
            EventType::REJOIN => 'Rejoin',
            EventType::CONFIRMATION => 'Confirmation',
            EventType::ASSIGNMENT_CHANGE => 'Assignment change',
            EventType::TYPE_CHANGE => 'Type change',
            EventType::SUSPENSION => 'Suspension',
            EventType::REINSTATEMENT => 'Reinstatement',
            EventType::EXIT => 'Exit',
            EventType::SISTER_COMPANY_TRANSFER_OUT => 'Transfer to sister company',
            EventType::SISTER_COMPANY_TRANSFER_IN => 'Transfer from sister company',
        };
    }

    private function eventDetail(EmploymentEvent $event): string
    {
        $detail = [];

        if ($event->type === EventType::SUSPENSION && ! empty($event->details['remarks'])) {
            $detail[] = 'remarks: '.$event->details['remarks'];
        }

        if ($event->type === EventType::EXIT && $this->employment->exit_reason !== null) {
            $detail[] = 'reason: '.strtolower(str_replace('_', ' ', $this->employment->exit_reason->value));
        }

        if (in_array($event->type, [EventType::SISTER_COMPANY_TRANSFER_OUT, EventType::SISTER_COMPANY_TRANSFER_IN, EventType::REJOIN], true) && $event->relatedEmployment) {
            $detail[] = 'employee no. '.$event->relatedEmployment->employee_no;
        }

        return implode(', ', $detail);
    }
}
