<?php

namespace Modules\CoreHr\Services;

use App\Models\User;
use App\Support\Reports\ReportEmploymentFilter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\EmploymentTimeProfile;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Enums\AddressType;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\EmployeeBankAccount;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveStatus;
use Modules\Leave\Enums\LedgerEntryKind;
use Modules\Leave\Models\LeaveLedgerEntry;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\PayRuleService;
use RuntimeException;

final class EmployeeDetailReportService
{
    public const DEFAULT_COLUMNS = [
        'employee_no',
        'name_with_initials',
        'nic',
        'hire_date',
        'appointment_date',
    ];

    /** Pay components hidden from employee report column pickers. */
    private const HIDDEN_PAY_COMPONENT_CODES = [
        'VIP_JOBS',
        'SAVINGS',
        'DEPOSIT',
        'WELFARE',
        'MEAL_BLD',
        'MEAL_LB',
        'MEAL_L',
        'BREAKFAST',
        'LUNCH',
        'DINNER',
        'HOSTEL',
        'MEAL_FINE',
    ];

    /**
     * @return array{
     *   hrm: array<string, string>,
     *   attendance: array<string, string>,
     *   payroll: array<string, string>,
     *   leave: array<string, string>
     * }
     */
    public function columnCatalog(User $user, string $reportType = ''): array
    {
        $groups = [
            'hrm' => [],
            'attendance' => [],
            'payroll' => [],
            'leave' => [],
        ];

        if ($user->can('employee.view')) {
            $groups['hrm'] = $this->hrmColumns($reportType);
            if ($user->can('employee.bank.view')) {
                $groups['hrm'] = array_merge($groups['hrm'], $this->bankColumns());
            }
        }

        if ($user->can('timecard.view')) {
            $groups['attendance'] = $this->attendanceColumns();
        }

        if ($user->can('compensation.view')) {
            $groups['payroll'] = $this->payrollColumns();
        }

        if ($user->can('leave.view')) {
            $groups['leave'] = $this->leaveColumns();
        }

        return $groups;
    }

    /**
     * Flat key => label of every column the user may select.
     *
     * @return array<string, string>
     */
    public function flatCatalog(User $user, string $reportType = ''): array
    {
        $flat = [];
        foreach ($this->columnCatalog($user, $reportType) as $columns) {
            foreach ($columns as $key => $label) {
                $flat[$key] = $label;
            }
        }

        return $flat;
    }

    /**
     * @param  array{
     *   status?: string|null,
     *   org_unit_id?: int|null,
     *   month?: string|null,
     *   selected_columns?: list<string>
     * }  $filters
     * @param  list<string>  $selectedColumns
     * @return array{title: string, headings: list<string>, rows: list<list<string|null>>}
     */
    public function run(Company $company, array $filters, array $selectedColumns, User $user): array
    {
        $catalog = $this->flatCatalog($user, (string) ($filters['report_type'] ?? ''));
        $keys = array_values(array_filter(
            $selectedColumns,
            fn (string $key): bool => array_key_exists($key, $catalog),
        ));

        if ($keys === []) {
            throw new RuntimeException('Select at least one column.');
        }

        $needsPeriod = $this->needsPeriod($keys);
        $period = null;
        if ($needsPeriod) {
            $period = $this->resolvePeriod($company, (string) ($filters['month'] ?? ''));
        }

        $asOf = $period !== null
            ? CarbonImmutable::parse($period->end_date)->toDateString()
            : CarbonImmutable::now(config('app.timezone'))->toDateString();

        $employments = $this->queryEmployments($company, $filters, $asOf);
        $summaries = $needsPeriod && $this->hasAttendanceKey($keys) && $period !== null
            ? $this->loadSummaries($period, $employments->pluck('id')->all())
            : collect();
        $compensations = $this->hasPayrollKey($keys)
            ? $this->loadCompensations($employments->pluck('id')->all(), $asOf)
            : collect();
        $componentFigures = $this->hasComponentKey($keys)
            ? $this->loadComponentFigures($employments->pluck('id')->all(), $asOf)
            : [];
        $banks = $this->hasBankKey($keys)
            ? $this->loadBanks($employments->pluck('id')->all(), $asOf)
            : collect();
        $fingerprints = $this->hasFingerprintKey($keys)
            ? $this->loadFingerprints($employments->pluck('id')->all())
            : collect();
        $leaveTypes = $this->hasLeaveKey($keys)
            ? LeaveType::query()->where('is_active', true)->orderBy('code')->get()
            : collect();
        $leaveBalances = $period !== null && $this->hasLeaveKey($keys)
            ? $this->loadLeaveFigures($employments->pluck('id')->all(), $period, $leaveTypes)
            : [];

        $headings = array_map(fn (string $key): string => $catalog[$key], $keys);
        $rows = [];

        foreach ($employments as $employment) {
            $row = [];
            foreach ($keys as $key) {
                $row[] = $this->cell(
                    $key,
                    $employment,
                    $asOf,
                    $summaries->get($employment->id),
                    $compensations->get($employment->id),
                    $banks->get($employment->id),
                    array_merge(
                        $leaveBalances[$employment->id] ?? [],
                        $componentFigures[$employment->id] ?? [],
                    ),
                    $fingerprints->get($employment->id, collect()),
                );
            }
            $rows[] = $row;
        }

        return [
            'title' => 'Employee Detail Report',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /** @return array<string, string> */
    private function hrmColumns(string $reportType = ''): array
    {
        $columns = [
            'employee_no' => 'Employee no.',
            'full_name' => 'Full name',
            'name_with_initials' => 'Name with initials',
            'calling_name' => 'Calling name',
            'nic' => 'NIC',
            'passport_no' => 'Passport no.',
            'driving_licence_no' => 'Driving licence no.',
            'date_of_birth' => 'Date of birth',
            'gender' => 'Gender',
            'marital_status' => 'Marital status',
            'nationality' => 'Nationality',
            'landline_no' => 'Landline',
            'office_no' => 'Office phone',
            'mobile' => 'Mobile',
            'email' => 'Email',
            'address_permanent' => 'Permanent address',
            'address_current' => 'Current address',
            'emergency_name' => 'Emergency contact',
            'emergency_relationship' => 'Emergency relationship',
            'emergency_phone' => 'Emergency phone',
            'region' => 'Region',
            'province' => 'Province',
            'electorate' => 'Electorate',
            'gn_division' => 'GN division',
            'distance_km' => 'Distance (km)',
            'arrive_work_from' => 'Arrive work from',
            'type' => 'Employment type',
            'hire_date' => 'Date of join',
            'appointment_date' => 'Date of appointment',
            'epf_no' => 'EPF no.',
            'employee_category' => 'Employee category',
            'staff_work_category' => 'Employment Regulations',
            'org_unit' => 'Org unit',
            'department' => 'Department',
            'section' => 'Section',
            'subsection' => 'Subsection',
            'designation' => 'Designation',
            'fingerprint_id' => 'Fingerprint ID',
            'shift' => 'Shift',
            'ot_mode' => 'OT mode',
            'late_deduction' => 'Late',
            'evening_late' => 'Early',
            'hostel_available' => 'Hostel',
            'exit_date' => 'Exit date',
            'exit_reason' => 'Exit reason',
        ];

        if ($reportType === 'active') {
            unset($columns['exit_date'], $columns['exit_reason']);
        }

        return $columns;
    }

    /** @return array<string, string> */
    private function bankColumns(): array
    {
        return [
            'bank_name' => 'Bank',
            'bank_branch' => 'Bank branch',
            'account_no' => 'Account no.',
        ];
    }

    /** @return array<string, string> */
    private function attendanceColumns(): array
    {
        return [
            'att_mode' => 'Attendance mode',
            'employed_days' => 'Employed days',
            'expected_days' => 'Expected working days',
            'worked_days' => 'Worked days',
            'full_days' => 'Full days',
            'half_days' => 'Half days',
            'short_days' => 'Short days',
            'short_leave_count' => 'Short leave',
            'paid_leave_days' => 'Paid leave days',
            'unpaid_leave_days' => 'Unpaid leave days',
            'credited_days' => 'Credited days',
            'extra_days' => 'Extra days',
            'nopay_days' => 'No-pay days',
            'late_minutes_total' => 'Late minutes',
            'late_minutes_chargeable' => 'Chargeable late minutes',
            'ot_normal_hours' => 'OT hours',
            'ot_double_hours' => 'Double OT hours',
        ];
    }

    /** @return array<string, string> */
    private function payrollColumns(): array
    {
        return array_merge($this->basePayrollColumns(), $this->componentColumns());
    }

    /** @return array<string, string> */
    private function basePayrollColumns(): array
    {
        return [
            'basic_salary' => 'Basic salary',
            'ot_rate_mode' => 'OT rate mode',
            'ot_rate' => 'OT rate',
            'attendance_tier_code' => 'Attendance tier',
            'attendance_allowance_amount' => 'Attendance allowance amount',
            'food_breakfast' => 'Breakfast',
            'food_lunch' => 'Lunch',
            'food_dinner' => 'Dinner',
        ];
    }

    /** One column per attachable earning / deduction (Performance, Travel, Hostel, …). */
    /** @return array<string, string> */
    private function componentColumns(): array
    {
        $methods = [
            CalcMethod::FIXED->value,
            CalcMethod::PROPORTIONAL->value,
            CalcMethod::QUANTITY_RATE->value,
            CalcMethod::NIGHT_UNITS->value,
        ];

        $columns = [];
        foreach (
            PayComponent::query()
                ->where('is_active', true)
                ->whereIn('kind', [ComponentKind::EARNING->value, ComponentKind::DEDUCTION->value])
                ->whereIn('method', $methods)
                ->whereNotIn('code', self::HIDDEN_PAY_COMPONENT_CODES)
                ->orderBy('display_order')
                ->orderBy('code')
                ->get() as $component
        ) {
            $columns['pay_component_'.strtolower((string) $component->code)] = (string) $component->name;
        }

        return $columns;
    }

    /** @return array<string, string> */
    private function leaveColumns(): array
    {
        $columns = [];
        foreach (LeaveType::query()->where('is_active', true)->orderBy('code')->get() as $type) {
            $code = strtolower((string) $type->code);
            $name = (string) $type->name;
            $columns['leave_balance_'.$code] = $name.' balance';
            $columns['leave_available_'.$code] = $name.' available';
            $columns['leave_taken_'.$code] = $name.' taken';
        }

        return $columns;
    }

    /** @param  list<string>  $keys */
    public function needsPeriod(array $keys): bool
    {
        return $this->hasAttendanceKey($keys) || $this->hasLeaveKey($keys);
    }

    /** @param  list<string>  $keys */
    private function hasAttendanceKey(array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->attendanceColumns())) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $keys */
    private function hasLeaveKey(array $keys): bool
    {
        foreach ($keys as $key) {
            if (str_starts_with($key, 'leave_balance_')
                || str_starts_with($key, 'leave_available_')
                || str_starts_with($key, 'leave_taken_')) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $keys */
    private function hasPayrollKey(array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->basePayrollColumns())) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $keys */
    private function hasComponentKey(array $keys): bool
    {
        foreach ($keys as $key) {
            if (str_starts_with($key, 'pay_component_')) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $keys */
    private function hasBankKey(array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $this->bankColumns())) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $keys */
    private function hasFingerprintKey(array $keys): bool
    {
        return in_array('fingerprint_id', $keys, true);
    }

    private function resolvePeriod(Company $company, string $month): PayPeriod
    {
        if ($month === '' || preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            throw new RuntimeException('Select a month (YYYY-MM) for attendance or leave columns.');
        }

        [$year, $monthNum] = array_map('intval', explode('-', $month));
        $period = PayPeriod::query()
            ->where('company_id', $company->id)
            ->where('year', $year)
            ->where('month', $monthNum)
            ->first();

        if ($period === null) {
            throw new RuntimeException('No pay period exists for that month.');
        }

        return $period;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Employment>
     */
    private function queryEmployments(Company $company, array $filters, string $asOf): Collection
    {
        $query = Employment::query()
            ->where('company_id', $company->id)
            ->with([
                'person.contacts',
                'person.addresses',
                'person.emergencyContacts',
                'employeeCategory',
                'staffWorkCategory',
                'assignments' => fn ($q) => $q->with([
                    'orgUnit.parent.parent',
                    'designation',
                    'location',
                    'manager.person',
                ])->orderByDesc('effective_from'),
                'timeProfiles' => fn ($q) => $q->with('shift')->orderByDesc('effective_from'),
            ])
            ->orderBy((string) ($filters['order'] ?? 'employee_no') === 'exit_date' ? 'exit_date' : 'employee_no')
            ->orderBy('employee_no');

        $status = (string) ($filters['status'] ?? 'all');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', strtoupper($status));
        }

        $exitReason = (string) ($filters['exit_reason'] ?? '');
        if ($exitReason !== '') {
            $query->where('exit_reason', strtoupper($exitReason));
        }

        $exitFrom = (string) ($filters['exit_from'] ?? '');
        $exitTo = (string) ($filters['exit_to'] ?? '');
        if ($exitFrom !== '') {
            $query->whereDate('exit_date', '>=', $exitFrom);
        }
        if ($exitTo !== '') {
            $query->whereDate('exit_date', '<=', $exitTo);
        }

        $orgUnitId = (int) ($filters['org_unit_id'] ?? 0);
        if ($orgUnitId > 0) {
            $query->whereHas('assignments', function ($q) use ($orgUnitId, $asOf): void {
                $q->effectiveOn($asOf)->where('org_unit_id', $orgUnitId);
            });
        }

        ReportEmploymentFilter::constrainEmployments(
            $query,
            (string) ($filters['calling_name'] ?? ''),
            $filters['department_id'] ?? null,
            $asOf,
            $exitFrom !== '' ? $exitFrom : null,
            $exitTo !== '' ? $exitTo : null,
            (string) ($filters['employee_no'] ?? ''),
            $filters['employment_id'] ?? null,
        );

        return $query->get();
    }

    /**
     * @param  list<int>  $employmentIds
     * @return Collection<int, PeriodTimeSummary>
     */
    private function loadSummaries(PayPeriod $period, array $employmentIds): Collection
    {
        if ($employmentIds === []) {
            return collect();
        }

        $version = (int) (PeriodTimeSummary::query()
            ->where('pay_period_id', $period->id)
            ->max('version') ?? 1);

        return PeriodTimeSummary::query()
            ->where('pay_period_id', $period->id)
            ->where('version', $version)
            ->whereIn('employment_id', $employmentIds)
            ->get()
            ->keyBy('employment_id');
    }

    /**
     * @param  list<int>  $employmentIds
     * @return Collection<int, EmployeeCompensation>
     */
    private function loadCompensations(array $employmentIds, string $asOf): Collection
    {
        if ($employmentIds === []) {
            return collect();
        }

        return EmployeeCompensation::query()
            ->whereIn('employment_id', $employmentIds)
            ->effectiveOn($asOf)
            ->get()
            ->keyBy('employment_id');
    }

    /**
     * @param  list<int>  $employmentIds
     * @return array<int, array<string, string|null>>
     */
    private function loadComponentFigures(array $employmentIds, string $asOf): array
    {
        $figures = [];
        foreach ($employmentIds as $id) {
            $figures[$id] = [];
        }

        if ($employmentIds === []) {
            return $figures;
        }

        $rows = EmployeeComponent::query()
            ->with('payComponent')
            ->whereIn('employment_id', $employmentIds)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(function ($query) use ($asOf) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->get()
            ->groupBy('employment_id');

        foreach ($employmentIds as $employmentId) {
            foreach ($rows->get($employmentId, collect()) as $component) {
                $code = $component->payComponent?->code;
                if ($code === null || $code === '') {
                    continue;
                }

                $figures[$employmentId]['pay_component_'.strtolower((string) $code)]
                    = number_format((float) $component->amount, 2, '.', ',');
            }
        }

        return $figures;
    }

    /**
     * @param  list<int>  $employmentIds
     * @return Collection<int, EmployeeBankAccount>
     */
    private function loadBanks(array $employmentIds, string $asOf): Collection
    {
        if ($employmentIds === []) {
            return collect();
        }

        return EmployeeBankAccount::query()
            ->with(['bank', 'branch'])
            ->whereIn('employment_id', $employmentIds)
            ->effectiveOn($asOf)
            ->get()
            ->keyBy('employment_id');
    }

    /**
     * @param  list<int>  $employmentIds
     * @return Collection<int, Collection<int, BiometricEnrolment>>
     */
    private function loadFingerprints(array $employmentIds): Collection
    {
        if ($employmentIds === []) {
            return collect();
        }

        return BiometricEnrolment::query()
            ->whereIn('employment_id', $employmentIds)
            ->orderByDesc('valid_from')
            ->get()
            ->groupBy('employment_id');
    }

    /**
     * @param  list<int>  $employmentIds
     * @param  Collection<int, LeaveType>  $leaveTypes
     * @return array<int, array<string, string|null>>
     */
    private function loadLeaveFigures(array $employmentIds, PayPeriod $period, Collection $leaveTypes): array
    {
        $figures = [];
        foreach ($employmentIds as $id) {
            $figures[$id] = [];
        }

        if ($employmentIds === [] || $leaveTypes->isEmpty()) {
            return $figures;
        }

        $ledger = LeaveLedgerEntry::query()
            ->whereIn('employment_id', $employmentIds)
            ->where('pay_period_id', $period->id)
            ->get()
            ->groupBy('employment_id');

        $pending = LeaveRequest::query()
            ->whereIn('employment_id', $employmentIds)
            ->where('status', LeaveStatus::PENDING)
            ->whereDate('date', '>=', CarbonImmutable::parse($period->start_date)->toDateString())
            ->whereDate('date', '<=', CarbonImmutable::parse($period->end_date)->toDateString())
            ->get()
            ->groupBy('employment_id');

        foreach ($employmentIds as $employmentId) {
            $entries = $ledger->get($employmentId, collect());
            $pendingRows = $pending->get($employmentId, collect());

            foreach ($leaveTypes as $type) {
                $code = strtolower((string) $type->code);
                $typeEntries = $entries->where('leave_type_id', $type->id);
                $balance = (float) $typeEntries->sum('days');
                $taken = abs((float) $typeEntries
                    ->filter(function ($e): bool {
                        $kind = $e->kind instanceof LedgerEntryKind
                            ? $e->kind
                            : LedgerEntryKind::from((string) $e->kind);

                        return $kind === LedgerEntryKind::TAKEN;
                    })
                    ->sum('days'));
                $pendingDays = (float) $pendingRows->where('leave_type_id', $type->id)->sum('days');

                $figures[$employmentId]['leave_balance_'.$code] = $this->decimal($balance);
                $figures[$employmentId]['leave_available_'.$code] = $this->decimal($balance - $pendingDays);
                $figures[$employmentId]['leave_taken_'.$code] = $this->decimal($taken);
            }
        }

        return $figures;
    }

    /**
     * @param  array<string, string|null>  $leaveFigures
     */
    private function cell(
        string $key,
        Employment $employment,
        string $asOf,
        ?PeriodTimeSummary $summary,
        ?EmployeeCompensation $compensation,
        ?EmployeeBankAccount $bank,
        array $leaveFigures,
        Collection $fingerprints,
    ): ?string {
        if (isset($leaveFigures[$key])) {
            return $leaveFigures[$key];
        }

        $person = $employment->person;
        $rowAsOf = $employment->exit_date?->toDateString() ?? $asOf;
        $assignment = $employment->assignments
            ->first(function ($a) use ($rowAsOf): bool {
                $from = $a->effective_from?->toDateString() ?? '';
                $to = $a->effective_to?->toDateString();

                return $from <= $rowAsOf && ($to === null || $to >= $rowAsOf);
            });

        return match ($key) {
            'employee_no' => $employment->employee_no,
            'full_name' => $person?->full_name,
            'name_with_initials' => $person?->name_with_initials,
            'calling_name' => $person?->calling_name,
            'nic' => $person?->nic,
            'passport_no' => $person?->passport_no,
            'driving_licence_no' => $person?->driving_licence_no,
            'date_of_birth' => $person?->date_of_birth?->toDateString(),
            'gender' => $person?->gender?->value ?? (string) ($person?->gender ?? ''),
            'marital_status' => $person?->marital_status?->value ?? (string) ($person?->marital_status ?? ''),
            'nationality' => $person?->nationality,
            'title' => $person?->title,
            'landline_no' => $person?->landline_no,
            'office_no' => $person?->office_no,
            'mobile' => $this->contactValue($person?->contacts, ContactType::MOBILE),
            'email' => $this->contactValue($person?->contacts, ContactType::EMAIL),
            'work_email' => $this->contactValue($person?->contacts, ContactType::WORK_EMAIL),
            'address_permanent' => $this->formatAddress($person?->addresses, AddressType::PERMANENT),
            'address_current' => $this->formatAddress($person?->addresses, AddressType::CURRENT),
            'emergency_name' => $person?->emergencyContacts->first()?->name,
            'emergency_relationship' => $person?->emergencyContacts->first()?->relationship,
            'emergency_phone' => $person?->emergencyContacts->first()?->phone,
            'region' => $person?->region,
            'province' => $person?->province,
            'electorate' => $person?->electorate,
            'polling_division' => $person?->polling_division,
            'gn_division' => $person?->gn_division,
            'distance_km' => $person?->distance_km !== null ? (string) $person->distance_km : null,
            'arrive_work_from' => $person?->arrive_work_from?->value ?? (string) ($person?->arrive_work_from ?? ''),
            'type' => $employment->type?->value ?? (string) $employment->type,
            'status' => $employment->status instanceof EmploymentStatus
                ? $employment->status->value
                : (string) $employment->status,
            'hire_date' => $employment->hire_date?->toDateString(),
            'appointment_date' => ($employment->appointment_date ?? $employment->hire_date)?->toDateString(),
            'confirmation_due_date' => $employment->confirmation_due_date?->toDateString(),
            'confirmed_on' => $employment->confirmed_on?->toDateString(),
            'epf_liable' => $this->boolLabel($employment->epf_liable),
            'epf_no' => $employment->epf_no,
            'employee_category' => $employment->employeeCategory?->name,
            'staff_work_category' => $employment->staffWorkCategory?->name,
            'org_unit' => $assignment?->orgUnit?->name,
            'department' => $this->orgPart($assignment?->orgUnit, 'department'),
            'section' => $this->orgPart($assignment?->orgUnit, 'section'),
            'subsection' => $this->orgPart($assignment?->orgUnit, 'subsection'),
            'designation' => $assignment?->designation?->name,
            'fingerprint_id' => $this->fingerprintId($fingerprints, $rowAsOf),
            'shift' => $this->resolvedTime($employment, $rowAsOf)['shift'] ?? null,
            'ot_mode' => $this->resolvedTime($employment, $rowAsOf)['ot_mode'] ?? null,
            'late_deduction' => $this->resolvedTime($employment, $rowAsOf)['late_deduction'] ?? null,
            'evening_late' => $this->resolvedTime($employment, $rowAsOf)['evening_late'] ?? null,
            'location' => $assignment?->location?->name,
            'manager' => $assignment?->manager !== null
                ? trim(($assignment->manager->employee_no ?? '').' — '.($assignment->manager->person?->name_with_initials ?? ''), ' —')
                : null,
            'hrmis_active' => $this->boolLabel($employment->hrmis_active),
            'attendance_active' => $this->boolLabel($employment->attendance_active),
            'payroll_active' => $this->boolLabel($employment->payroll_active),
            'hostel_available' => $this->boolLabel($employment->hostel_available),
            'food_breakfast' => $this->boolLabel($employment->food_breakfast),
            'food_lunch' => $this->boolLabel($employment->food_lunch),
            'food_dinner' => $this->boolLabel($employment->food_dinner),
            'exit_date' => $employment->exit_date?->toDateString(),
            'exit_reason' => $employment->exit_reason?->value,
            'bank_name' => $bank?->bank?->name,
            'bank_branch' => $bank?->branch?->name,
            'account_no' => $bank?->account_no,
            'account_name' => $bank?->account_name,
            'is_cash' => $bank !== null ? $this->boolLabel($bank->is_cash) : null,
            'att_mode' => $summary?->attendance_mode?->value,
            'employed_days' => $summary !== null ? (string) $summary->employed_days : null,
            'expected_days' => $summary !== null ? $this->decimal($summary->expected_days) : null,
            'worked_days' => $summary !== null ? $this->decimal($summary->worked_days) : null,
            'full_days' => $summary !== null ? (string) $summary->full_days : null,
            'half_days' => $summary !== null ? (string) $summary->half_days : null,
            'short_days' => $summary !== null ? (string) $summary->short_days : null,
            'short_leave_count' => $summary !== null ? (string) $summary->short_leave_count : null,
            'paid_leave_days' => $summary !== null ? $this->decimal($summary->paid_leave_days) : null,
            'unpaid_leave_days' => $summary !== null ? $this->decimal($summary->unpaid_leave_days) : null,
            'credited_days' => $summary !== null ? $this->decimal($summary->credited_days) : null,
            'extra_days' => $summary !== null ? $this->decimal($summary->extra_days) : null,
            'nopay_days' => $summary !== null ? $this->decimal($summary->nopay_days) : null,
            'late_minutes_total' => $summary !== null ? (string) $summary->late_minutes_total : null,
            'late_minutes_chargeable' => $summary !== null ? (string) $summary->late_minutes_chargeable : null,
            'ot_normal_hours' => $summary !== null ? $this->hours($summary->ot_normal_minutes) : null,
            'ot_double_hours' => $summary !== null ? $this->hours($summary->ot_double_minutes) : null,
            'basic_salary' => $compensation !== null
                ? number_format((float) $compensation->basic_salary, 2, '.', ',')
                : null,
            'ot_rate_mode' => $compensation?->ot_rate_mode?->value,
            'ot_rate' => $compensation?->ot_rate !== null
                ? number_format((float) $compensation->ot_rate, 2, '.', ',')
                : null,
            'attendance_tier_code' => $compensation?->attendance_tier_code,
            'attendance_allowance_amount' => $this->attendanceAllowanceAmount($compensation, $asOf),
            'comp_effective_from' => $compensation?->effective_from?->toDateString(),
            default => null,
        };
    }

    private function attendanceAllowanceAmount(?EmployeeCompensation $compensation, string $asOf): ?string
    {
        $code = $compensation?->attendance_tier_code;
        if ($code === null || $code === '') {
            return null;
        }

        $tier = app(PayRuleService::class)->tier($code, $asOf);
        if ($tier === null) {
            return null;
        }

        return number_format((float) $tier->base_amount, 2, '.', ',');
    }

    private function contactValue(?Collection $contacts, ContactType $type): ?string
    {
        if ($contacts === null || $contacts->isEmpty()) {
            return null;
        }

        $ofType = $contacts->filter(fn ($c) => ($c->type instanceof ContactType ? $c->type : ContactType::from((string) $c->type)) === $type);
        $primary = $ofType->firstWhere('is_primary', true);

        return ($primary ?? $ofType->first())?->value;
    }

    private function formatAddress(?Collection $addresses, AddressType $type): ?string
    {
        if ($addresses === null || $addresses->isEmpty()) {
            return null;
        }

        $address = $addresses->first(fn ($a) => ($a->type instanceof AddressType ? $a->type : AddressType::from((string) $a->type)) === $type);
        if ($address === null) {
            return null;
        }

        $parts = array_filter([
            $address->line1,
            $address->line2,
            $address->city,
            $address->district,
            $address->postal_code,
        ], fn ($p) => $p !== null && $p !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }

    private function boolLabel(mixed $value): string
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No';
    }

    private function decimal(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function hours(mixed $minutes): string
    {
        return number_format(((float) $minutes) / 60, 2, '.', '');
    }

    private function orgPart(?OrgUnit $unit, string $part): ?string
    {
        if ($unit === null) {
            return null;
        }

        $unit->loadMissing(['parent.parent']);
        $type = $unit->type instanceof OrgUnitType ? $unit->type : OrgUnitType::tryFrom((string) $unit->type);

        $department = null;
        $section = null;
        $subsection = null;

        if ($type === OrgUnitType::DEPARTMENT) {
            $department = $unit->name;
        } elseif ($type === OrgUnitType::SECTION) {
            $section = $unit->name;
            $department = $unit->parent?->name;
        } elseif ($type === OrgUnitType::SUBSECTION) {
            $subsection = $unit->name;
            $section = $unit->parent?->name;
            $department = $unit->parent?->parent?->name;
        }

        return match ($part) {
            'department' => $department,
            'section' => $section,
            'subsection' => $subsection,
            default => null,
        };
    }

    /**
     * @param  Collection<int, BiometricEnrolment>  $enrolments
     */
    private function fingerprintId(Collection $enrolments, string $asOf): ?string
    {
        $enrolment = $enrolments->first(function ($row) use ($asOf): bool {
            $from = $row->valid_from?->toDateString() ?? '';
            $to = $row->valid_to?->toDateString();

            return $from !== '' && $from <= $asOf && ($to === null || $to >= $asOf);
        });

        return $enrolment !== null ? (string) $enrolment->device_user_id : null;
    }

    /**
     * @return array{shift: ?string, ot_mode: ?string, late_deduction: ?string, evening_late: ?string}
     */
    private function resolvedTime(Employment $employment, string $asOf): array
    {
        $empty = [
            'shift' => null,
            'ot_mode' => null,
            'late_deduction' => null,
            'evening_late' => null,
        ];

        $employment->loadMissing(['timeProfiles.shift', 'employeeCategory']);
        $profile = $employment->timeProfiles->first(function (EmploymentTimeProfile $profile) use ($asOf): bool {
            $from = $profile->effective_from?->toDateString() ?? '';
            $to = $profile->effective_to?->toDateString();

            return $from <= $asOf && ($to === null || $to >= $asOf);
        });

        if ($profile === null) {
            return $empty;
        }

        $resolved = app(TimeProfileService::class)->resolve($employment, $profile);

        return [
            'shift' => $profile->shift?->name,
            'ot_mode' => $resolved['ot_mode']->value,
            'late_deduction' => $this->boolLabel($resolved['late_deduction']),
            'evening_late' => $this->boolLabel($resolved['evening_late']),
        ];
    }
}
