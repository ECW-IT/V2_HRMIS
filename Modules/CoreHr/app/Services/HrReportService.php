<?php

namespace Modules\CoreHr\Services;

use App\Models\User;
use App\Support\Reports\ReportEmploymentFilter;
use Carbon\CarbonImmutable;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EventType;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Models\Assignment;
use Modules\CoreHr\Models\EmployeeBankAccount;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\EmploymentEvent;
use Modules\Leave\Models\LeaveRequest;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Models\EmployeeCompensation;
use RuntimeException;

final class HrReportService
{
    public const TYPES = [
        'detail' => 'Employee Detail Report',
        'summary' => 'Employee Summary Sheet',
        'active' => 'Active Employees',
        'inactive' => 'Inactive Employees',
        'resigned' => 'Resigned Employees',
        'recruitment' => 'New Recruitment',
        'history' => 'Employment History',
        'increments' => 'Salary Increment Report',
        'probation' => 'Probation Confirmation List',
        'birthdays' => 'Birthday List',
        'electorate' => 'Electorate List',
        'leave' => 'Leave Applied Report',
    ];

    /**
     * @param  array{
     *   employment_id?: int|null,
     *   date_from?: string|null,
     *   date_to?: string|null,
     *   month?: string|null,
     *   leave_type_id?: int|null,
     *   status?: string|null,
     *   org_unit_id?: int|null,
     *   employee_no?: string|null,
     *   calling_name?: string|null,
     *   department_id?: int|null,
     *   selected_columns?: list<string>,
     *   user?: User|null
     * }  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function run(string $type, Company $company, array $filters = []): array
    {
        if (! array_key_exists($type, self::TYPES)) {
            throw new RuntimeException('Unknown report type.');
        }

        return match ($type) {
            'detail' => $this->detail($company, $filters),
            'summary' => $this->summary($company, (int) ($filters['employment_id'] ?? 0), $filters),
            'active' => $this->statusList($company, EmploymentStatus::ACTIVE, $filters),
            'inactive' => $this->statusList($company, EmploymentStatus::SUSPENDED, $filters),
            'resigned' => $this->resigned($company, (string) ($filters['date_from'] ?? ''), (string) ($filters['date_to'] ?? ''), $filters),
            'recruitment' => $this->recruitment($company, (string) ($filters['date_from'] ?? ''), (string) ($filters['date_to'] ?? ''), $filters),
            'history' => $this->history($company, (int) ($filters['employment_id'] ?? 0), $filters),
            'increments' => $this->increments($company, (string) ($filters['date_from'] ?? ''), (string) ($filters['date_to'] ?? ''), $filters),
            'probation' => $this->probation($company, (string) ($filters['month'] ?? ''), $filters),
            'birthdays' => $this->birthdays($company, (string) ($filters['month'] ?? ''), $filters),
            'electorate' => $this->electorate($company, $filters),
            'leave' => $this->leave($company, $filters),
            default => throw new RuntimeException('Unknown report type.'),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function detail(Company $company, array $filters): array
    {
        $user = $filters['user'] ?? null;
        if (! $user instanceof User) {
            throw new RuntimeException('Authentication required.');
        }

        $selected = $filters['selected_columns'] ?? [];
        if (! is_array($selected)) {
            $selected = [];
        }

        $filters['report_type'] = 'detail';

        return app(EmployeeDetailReportService::class)->run(
            $company,
            $filters,
            array_values(array_filter($selected, fn ($k) => is_string($k) && $k !== '')),
            $user,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function summary(Company $company, int $employmentId, array $filters = []): array
    {
        if ($employmentId < 1) {
            throw new RuntimeException('Select an employee.');
        }

        $e = Employment::query()
            ->where('company_id', $company->id)
            ->with([
                'person',
                'assignments' => fn ($q) => $q->with(['designation', 'orgUnit'])->orderByDesc('effective_from'),
            ])
            ->findOrFail($employmentId);

        if (! $this->employmentMatches($e, $filters)) {
            return [
                'title' => self::TYPES['summary'],
                'headings' => ['Field', 'Value'],
                'rows' => [],
            ];
        }

        $assignment = $e->assignments->first();
        $bank = EmployeeBankAccount::query()
            ->where('employment_id', $e->id)
            ->whereNull('effective_to')
            ->orderByDesc('effective_from')
            ->first();

        $rows = [
            ['Employee no.', $e->employee_no],
            ['Name', $e->person->name_with_initials],
            ['NIC', $e->person->nic],
            ['Status', $e->status instanceof EmploymentStatus ? $e->status->value : (string) $e->status],
            ['Hire date', $e->hire_date?->toDateString()],
            ['Date of appointment', ($e->appointment_date ?? $e->hire_date)?->toDateString()],
            ['Type', $e->type?->value ?? (string) $e->type],
            ['Employee category', $e->employeeCategory?->name],
            ['Designation', $assignment?->designation?->name],
            ['Org unit', $assignment?->orgUnit?->name],
            ['Bank account', $bank?->account_no],
            ['Electorate', $e->person->electorate],
            ['Polling division', $e->person->polling_division],
            ['GN division', $e->person->gn_division],
        ];

        return [
            'title' => self::TYPES['summary'],
            'headings' => ['Field', 'Value'],
            'rows' => $rows,
        ];
    }

    /**
     * Active/inactive list using the same selectable columns as the detail report.
     *
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function statusList(Company $company, EmploymentStatus $status, array $filters = []): array
    {
        $key = $status === EmploymentStatus::ACTIVE ? 'active' : 'inactive';
        $user = $filters['user'] ?? null;
        if (! $user instanceof User) {
            throw new RuntimeException('Authentication required.');
        }

        $selected = $filters['selected_columns'] ?? [];
        if (! is_array($selected)) {
            $selected = [];
        }

        $result = app(EmployeeDetailReportService::class)->run(
            $company,
            [
                'report_type' => $key,
                'status' => $status->value,
                'org_unit_id' => $filters['org_unit_id'] ?? null,
                'employee_no' => $filters['employee_no'] ?? null,
                'employment_id' => $filters['employment_id'] ?? null,
                'calling_name' => $filters['calling_name'] ?? null,
                'department_id' => $filters['department_id'] ?? null,
                'month' => $filters['month'] ?? null,
            ],
            array_values(array_filter($selected, fn ($k) => is_string($k) && $k !== '')),
            $user,
        );

        $result['title'] = self::TYPES[$key];

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function resigned(Company $company, string $from, string $to, array $filters = []): array
    {
        [$from, $to] = $this->requireRange($from, $to);

        $user = $filters['user'] ?? null;
        if (! $user instanceof User) {
            throw new RuntimeException('Authentication required.');
        }

        $selected = $filters['selected_columns'] ?? [];
        if (! is_array($selected)) {
            $selected = [];
        }

        $result = app(EmployeeDetailReportService::class)->run(
            $company,
            [
                'report_type' => 'resigned',
                'status' => EmploymentStatus::EXITED->value,
                'exit_reason' => ExitReason::RESIGNATION->value,
                'exit_from' => $from,
                'exit_to' => $to,
                'order' => 'exit_date',
                'org_unit_id' => $filters['org_unit_id'] ?? null,
                'employee_no' => $filters['employee_no'] ?? null,
                'employment_id' => $filters['employment_id'] ?? null,
                'calling_name' => $filters['calling_name'] ?? null,
                'department_id' => $filters['department_id'] ?? null,
                'month' => $filters['month'] ?? null,
            ],
            array_values(array_filter($selected, fn ($k) => is_string($k) && $k !== '')),
            $user,
        );

        $result['title'] = self::TYPES['resigned'];

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function recruitment(Company $company, string $from, string $to, array $filters = []): array
    {
        [$from, $to] = $this->requireRange($from, $to);

        $query = Employment::query()
            ->where('company_id', $company->id)
            ->whereDate('hire_date', '>=', $from)
            ->whereDate('hire_date', '<=', $to)
            ->with('person')
            ->orderBy('hire_date');
        $this->constrainEmployments($query, $filters, $from, $from, $to);

        $rows = $query
            ->get()
            ->map(fn (Employment $e) => [
                $e->employee_no,
                $e->person->name_with_initials,
                $e->hire_date?->toDateString(),
                ($e->appointment_date ?? $e->hire_date)?->toDateString(),
                $e->type?->value ?? (string) $e->type,
                $e->status instanceof EmploymentStatus ? $e->status->value : (string) $e->status,
            ])
            ->all();

        return [
            'title' => self::TYPES['recruitment'],
            'headings' => ['Employee no.', 'Name', 'Hire date', 'Date of appointment', 'Type', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function history(Company $company, int $employmentId, array $filters = []): array
    {
        if ($employmentId < 1) {
            throw new RuntimeException('Select an employee.');
        }

        $e = Employment::query()->where('company_id', $company->id)->findOrFail($employmentId);

        if (! $this->employmentMatches($e, $filters)) {
            return [
                'title' => self::TYPES['history'],
                'headings' => ['Date', 'Kind', 'Detail', 'Extra'],
                'rows' => [],
            ];
        }

        $eventRows = EmploymentEvent::query()
            ->where('employment_id', $e->id)
            ->orderBy('event_date')
            ->orderBy('id')
            ->get()
            ->map(fn (EmploymentEvent $ev) => [
                $ev->event_date?->toDateString(),
                'Event',
                $ev->type instanceof EventType ? $ev->type->value : (string) $ev->type,
                is_array($ev->details) ? json_encode($ev->details) : null,
            ]);

        $assignmentRows = Assignment::query()
            ->where('employment_id', $e->id)
            ->with(['designation', 'orgUnit'])
            ->orderBy('effective_from')
            ->get()
            ->map(fn (Assignment $a) => [
                $a->effective_from?->toDateString(),
                'Assignment',
                trim(($a->orgUnit?->name ?? '').' / '.($a->designation?->name ?? ''), ' /'),
                $a->effective_to?->toDateString(),
            ]);

        $rows = $eventRows->concat($assignmentRows)
            ->sortBy(fn ($r) => $r[0] ?? '')
            ->values()
            ->all();

        return [
            'title' => self::TYPES['history'],
            'headings' => ['Date', 'Kind', 'Detail', 'Extra'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function increments(Company $company, string $from, string $to, array $filters = []): array
    {
        [$from, $to] = $this->requireRange($from, $to);

        $query = EmployeeCompensation::query()
            ->where('company_id', $company->id)
            ->whereDate('effective_from', '>=', $from)
            ->whereDate('effective_from', '<=', $to)
            ->with(['employment.person'])
            ->orderBy('effective_from');
        $query->whereHas('employment', function ($employment) use ($filters, $from, $to): void {
            $this->constrainEmployments($employment, $filters, $from, $from, $to);
        });

        $rows = $query
            ->get()
            ->map(fn (EmployeeCompensation $c) => [
                $c->employment?->employee_no,
                $c->employment?->person?->name_with_initials,
                $c->effective_from?->toDateString(),
                number_format((float) $c->basic_salary, 2, '.', ','),
                $c->change_reason,
            ])
            ->all();

        return [
            'title' => self::TYPES['increments'],
            'headings' => ['Employee no.', 'Name', 'Effective from', 'Basic salary', 'Reason'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function probation(Company $company, string $month, array $filters = []): array
    {
        $month = $this->requireMonth($month);
        $start = CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->endOfMonth();

        $query = Employment::query()
            ->where('company_id', $company->id)
            ->where(function ($q) use ($start, $end) {
                $q->where(function ($inner) use ($start, $end) {
                    $inner->whereDate('confirmation_due_date', '>=', $start->toDateString())
                        ->whereDate('confirmation_due_date', '<=', $end->toDateString());
                })->orWhere(function ($inner) use ($start, $end) {
                    $inner->whereDate('confirmed_on', '>=', $start->toDateString())
                        ->whereDate('confirmed_on', '<=', $end->toDateString());
                });
            })
            ->with('person')
            ->orderBy('employee_no');
        $this->constrainEmployments($query, $filters, $end->toDateString(), $start->toDateString(), $end->toDateString());

        $rows = $query
            ->get()
            ->map(fn (Employment $e) => [
                $e->employee_no,
                $e->person->name_with_initials,
                $e->confirmation_due_date?->toDateString(),
                $e->confirmed_on?->toDateString(),
                $e->type?->value ?? (string) $e->type,
            ])
            ->all();

        return [
            'title' => self::TYPES['probation'],
            'headings' => ['Employee no.', 'Name', 'Confirmation due', 'Confirmed on', 'Type'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function birthdays(Company $company, string $month, array $filters = []): array
    {
        $month = $this->requireMonth($month);
        $monthNum = (int) substr($month, 5, 2);

        $query = Employment::query()
            ->where('company_id', $company->id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->whereHas('person', fn ($q) => $q->whereMonth('date_of_birth', $monthNum))
            ->with('person')
            ->orderBy('employee_no');
        $this->constrainEmployments($query, $filters, CarbonImmutable::now(config('app.timezone'))->toDateString());

        $rows = $query
            ->get()
            ->map(fn (Employment $e) => [
                $e->employee_no,
                $e->person->name_with_initials,
                $e->person->date_of_birth?->format('m-d'),
            ])
            ->all();

        return [
            'title' => self::TYPES['birthdays'],
            'headings' => ['Employee no.', 'Name', 'Birthday (mm-dd)'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function electorate(Company $company, array $filters = []): array
    {
        $query = Employment::query()
            ->where('company_id', $company->id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->with('person')
            ->orderBy('employee_no');
        $this->constrainEmployments($query, $filters, CarbonImmutable::now(config('app.timezone'))->toDateString());

        $rows = $query
            ->get()
            ->map(fn (Employment $e) => [
                $e->employee_no,
                $e->person->name_with_initials,
                $e->person->electorate,
                $e->person->polling_division,
                $e->person->gn_division,
            ])
            ->all();

        return [
            'title' => self::TYPES['electorate'],
            'headings' => ['Employee no.', 'Name', 'Electorate', 'Polling division', 'GN division'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    private function leave(Company $company, array $filters): array
    {
        [$from, $to] = $this->requireRange(
            (string) ($filters['date_from'] ?? ''),
            (string) ($filters['date_to'] ?? ''),
        );

        $query = LeaveRequest::query()
            ->where('company_id', $company->id)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->with(['employment.person', 'leaveType'])
            ->orderBy('date')
            ->orderBy('id');

        $leaveTypeId = (int) ($filters['leave_type_id'] ?? 0);
        if ($leaveTypeId > 0) {
            $query->where('leave_type_id', $leaveTypeId);
        }
        $query->whereHas('employment', function ($employment) use ($filters, $from, $to): void {
            $this->constrainEmployments($employment, $filters, $from, $from, $to);
        });

        $rows = $query
            ->get()
            ->map(fn (LeaveRequest $r) => [
                $r->employment?->employee_no,
                $r->employment?->person?->name_with_initials,
                $r->leaveType?->name ?? $r->leaveType?->code,
                $r->date?->toDateString(),
                $r->portion?->value,
                (string) $r->days,
                $r->status?->value,
            ])
            ->all();

        return [
            'title' => self::TYPES['leave'],
            'headings' => ['Employee no.', 'Name', 'Leave type', 'Date', 'Portion', 'Days', 'Status'],
            'rows' => $rows,
        ];
    }

    /** @param  array<string, mixed>  $filters */
    private function constrainEmployments($query, array $filters, string $asOf, ?string $from = null, ?string $to = null): void
    {
        ReportEmploymentFilter::constrainEmployments(
            $query,
            (string) ($filters['calling_name'] ?? ''),
            $filters['department_id'] ?? null,
            $asOf,
            $from,
            $to,
            (string) ($filters['employee_no'] ?? ''),
            $filters['employment_id'] ?? null,
        );
    }

    /** @param  array<string, mixed>  $filters */
    private function employmentMatches(Employment $employment, array $filters): bool
    {
        return ReportEmploymentFilter::employmentMatches(
            $employment,
            CarbonImmutable::now(config('app.timezone'))->toDateString(),
            (string) ($filters['calling_name'] ?? ''),
            $filters['department_id'] ?? null,
            null,
            null,
            (string) ($filters['employee_no'] ?? ''),
            $filters['employment_id'] ?? null,
        );
    }

    /** @return array{0: string, 1: string} */
    private function requireRange(string $from, string $to): array
    {
        if ($from === '' || $to === '') {
            throw new RuntimeException('Select a date range.');
        }
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = CarbonImmutable::parse($to)->toDateString();
        if ($to < $from) {
            throw new RuntimeException('The end date cannot be before the start date.');
        }

        return [$from, $to];
    }

    private function requireMonth(string $month): string
    {
        if ($month === '' || preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            throw new RuntimeException('Select a month (YYYY-MM).');
        }

        return $month;
    }
}
