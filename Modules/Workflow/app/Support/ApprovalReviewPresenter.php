<?php

namespace Modules\Workflow\Support;

use App\Support\MoneyDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Attendance\Enums\AdjustmentType;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Models\AttendanceAdjustment;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Models\Bank;
use Modules\CoreHr\Models\BankBranch;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\PersonContact;
use Modules\CoreHr\Models\PersonDependent;
use Modules\CoreHr\Models\PersonEmergencyContact;
use Modules\CoreHr\Models\PersonExperience;
use Modules\CoreHr\Models\PersonQualification;
use Modules\CoreHr\Services\BankAccountService;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayRunLine;
use Modules\Payroll\Services\CompensationService;
use Modules\Workflow\Models\ApprovalRequest;

final class ApprovalReviewPresenter
{
    private const OPERATIONS = [
        'UPDATE_PERSON' => 'Personal details',
        'UPSERT_CONTACT' => 'Contact',
        'REMOVE_CONTACT' => 'Remove contact',
        'UPSERT_CHILD' => 'Personal record',
        'REMOVE_CHILD' => 'Remove personal record',
        'UPDATE_CLASSIFICATION' => 'Employment classification',
        'UPDATE_STAFF_CATEGORY' => 'Employment Regulations',
        'UPDATE_MODULE_FLAGS' => 'Module flags',
        'SET_BANK' => 'Bank account',
        'CHANGE_ASSIGNMENT' => 'Change assignment',
        'CONFIRM' => 'Confirm employment',
        'SUSPEND' => 'Suspend',
        'REINSTATE' => 'Reinstate',
        'EXIT' => 'Exit',
        'SISTER_TRANSFER' => 'Sister company transfer',
        'SET_TIME_PROFILE' => 'Time profile',
        'UPDATE_EMPLOYMENT_DETAILS' => 'Employment details',
        'UPDATE_APPOINTMENT' => 'Date of appointment',
        'ENROL_BIOMETRIC' => 'Fingerprint enrolment',
        'SET_COMPENSATION' => 'Compensation',
        'ADD_COMPONENT' => 'Add component',
        'CHANGE_COMPONENT' => 'Change component',
        'END_COMPONENT' => 'End component',
    ];

    private const FIELD_LABELS = [
        'calling_name' => 'Calling name',
        'full_name' => 'Full name',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'middle_name' => 'Middle name',
        'name_with_initials' => 'Name with initials',
        'title' => 'Title',
        'nic' => 'NIC',
        'date_of_birth' => 'Date of birth',
        'gender' => 'Gender',
        'marital_status' => 'Marital status',
        'nationality' => 'Nationality',
        'driving_licence_no' => 'Driving licence no.',
        'landline_no' => 'Landline no.',
        'office_no' => 'Office no.',
        'region' => 'Religion',
        'arrive_work_from' => 'Arrive work from',
        'province' => 'Province',
        'electorate_district' => 'Electorate district',
        'gn_division' => 'GN division',
        'distance_km' => 'Distance (km)',
        'addresses' => 'Addresses',
        'org_unit_id' => 'Department / section',
        'designation_id' => 'Designation',
        'grade_id' => 'Grade',
        'location_id' => 'Location',
        'manager_employment_id' => 'Reports to',
        'reason' => 'Reason',
        'on' => 'Effective on',
        'from' => 'Effective from',
        'last_day' => 'Last working day',
        'remarks' => 'Remarks',
        'to_company_id' => 'Target company',
        'name' => 'Name',
        'employee_category_id' => 'Employee category',
        'staff_work_category_id' => 'Employment Regulations',
        'hrmis_active' => 'HRMIS active',
        'attendance_active' => 'Attendance active',
        'payroll_active' => 'Payroll active',
        'is_cash' => 'Paid in cash',
        'bank_id' => 'Bank',
        'bank_branch_id' => 'Branch',
        'account_no' => 'Account no.',
        'account_name' => 'Account name',
        'effective_from' => 'Effective from',
        'shift_id' => 'Shift',
        'ot_mode' => 'OT mode',
        'late_deduction' => 'Morning late',
        'evening_late' => 'Evening late',
        'break_available' => 'Break available',
        'attendance_mode' => 'Attendance mode',
        'epf_liable' => 'EPF liable',
        'epf_no' => 'EPF no.',
        'confirmation_due_date' => 'Confirmation due',
        'hostel_available' => 'Hostel available',
        'food_breakfast' => 'Breakfast',
        'food_lunch' => 'Lunch',
        'food_dinner' => 'Dinner',
        'appointment_date' => 'Date of appointment',
        'device_group' => 'Device group',
        'device_user_id' => 'Device user ID',
        'is_primary' => 'Primary contact',
        'value' => 'Contact',
        'phone' => 'Phone',
        'relationship' => 'Relationship',
        'institute' => 'Institute',
        'year' => 'Year',
        'employer' => 'Employer',
        'job_title' => 'Job title',
        'from_date' => 'From',
        'to_date' => 'To',
        'address' => 'Address',
        'amount' => 'Amount',
        'instalments' => 'Instalments',
        'first_month' => 'First month',
        'pay_period_id' => 'Pay period',
        'component_code' => 'Component',
        'employee_component_id' => 'Component',
        'basic_salary' => 'Basic salary',
        'ot_rate_mode' => 'OT rate mode',
        'ot_rate' => 'OT rate',
        'attendance_tier_code' => 'Attendance tier',
        'change_reason' => 'Change reason',
        'to' => 'Effective to',
        'note' => 'Note',
    ];

    /**
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    public static function rows(ApprovalRequest $request, bool $revealBankAccount = true): array
    {
        $payload = $request->payload ?? [];
        if ($payload === []) {
            return [];
        }

        $subject = null;
        if ($request->subject_type && $request->subject_id) {
            $subject = $request->subject_type::query()->find($request->subject_id);
        }

        $rows = [];

        $request->loadMissing('definition');
        if ($request->definition?->code === 'ATTENDANCE_ADJUSTMENT') {
            return self::attendanceAdjustmentRows($payload);
        }

        if ($request->definition?->code === 'PAY_RUN_OVERRIDE') {
            return self::payRunOverrideRows($payload);
        }

        if ($request->definition?->code === 'PAY_RUN_UNLOCK') {
            $period = (string) ($payload['pay_run_period'] ?? '—');

            return [
                self::row('Pay run period', '—', $period, true),
                self::row('Year', '—', (string) ($payload['pay_run_year'] ?? '—'), true),
                self::row('Month', '—', (string) ($payload['pay_run_month'] ?? '—'), true),
                self::row('Reason', '—', (string) ($payload['reason'] ?? '—'), true),
            ];
        }

        if ($request->definition?->code === 'SALARY_ADVANCE') {
            return self::salaryAdvanceRows($payload);
        }

        if ($request->definition?->code === 'SALARY_ADVANCE_GROUP') {
            return self::salaryAdvanceGroupRows($payload);
        }

        if ($request->definition?->code === 'LOAN') {
            return self::loanRows($payload);
        }

        if (isset($payload['operation']) && is_string($payload['operation'])
            && $payload['operation'] !== 'UPDATE_STAFF_CATEGORY') {
            $rows[] = self::row(
                'Operation',
                '—',
                self::OPERATIONS[$payload['operation']] ?? self::label($payload['operation']),
                true,
            );
        }

        if (($payload['operation'] ?? null) === 'SET_COMPENSATION' && $subject instanceof Employment) {
            array_push($rows, ...self::setCompensationDiffRows($subject, $payload));

            return $rows;
        }

        if (in_array($payload['operation'] ?? null, ['ADD_COMPONENT', 'CHANGE_COMPONENT', 'END_COMPONENT'], true)) {
            array_push($rows, ...self::componentChangeRows($payload));

            return $rows;
        }

        foreach ($payload as $key => $value) {
            if (in_array($key, ['operation', 'approval_module'], true)) {
                continue;
            }

            if (($payload['operation'] ?? null) === 'UPDATE_STAFF_CATEGORY'
                && in_array($key, ['from', 'on', 'effective_from', 'effective_to', 'to'], true)) {
                continue;
            }

            if ($key === 'person' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::personDiffRows($subject, $value));

                continue;
            }

            if ($key === 'changes' && is_array($value) && $subject instanceof Employment) {
                $from = is_string($payload['from'] ?? null) ? $payload['from'] : null;
                array_push($rows, ...self::assignmentDiffRows($subject, $value, $from));

                continue;
            }

            if ($key === 'kind') {
                continue;
            }

            if ($key === 'contact' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::contactRows($subject, $value));

                continue;
            }

            if ($key === 'contact_id' && $subject instanceof Employment) {
                array_push($rows, ...self::removeContactRows($subject, (int) $value));

                continue;
            }

            if ($key === 'child' && is_array($value) && $subject instanceof Employment) {
                $kind = is_string($payload['kind'] ?? null) ? $payload['kind'] : '';
                array_push($rows, ...self::childRows($subject, $kind, $value));

                continue;
            }

            if ($key === 'child_id' && $subject instanceof Employment) {
                $kind = is_string($payload['kind'] ?? null) ? $payload['kind'] : '';
                array_push($rows, ...self::removeChildRows($subject, $kind, (int) $value));

                continue;
            }

            if ($key === 'classification' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::classificationRows($subject, $value));

                continue;
            }

            if ($key === 'flags' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::flagRows($subject, $value));

                continue;
            }

            if ($key === 'staff_work_category_id' && $subject instanceof Employment) {
                array_push($rows, ...self::staffCategoryRows($subject, $value));

                continue;
            }

            if ($key === 'account' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::bankRows($subject, $value, $revealBankAccount));

                continue;
            }

            if ($key === 'profile' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::timeProfileDiffRows($subject, $value));

                continue;
            }

            if ($key === 'details' && is_array($value) && $subject instanceof Employment) {
                array_push($rows, ...self::employmentDetailsDiffRows($subject, $value));

                continue;
            }

            if ($key === 'assignment' && is_array($value)) {
                foreach ($value as $field => $requested) {
                    $rows[] = self::row(
                        self::FIELD_LABELS[$field] ?? self::label((string) $field),
                        '—',
                        self::formatAssignmentValue((string) $field, $requested),
                        true,
                    );
                }

                continue;
            }

            if ($key === 'new_employment' && is_array($value)) {
                if ($value === []) {
                    continue;
                }
                $rows[] = self::row('New employment', '—', count($value).' fields', true);

                continue;
            }

            if ($key === 'component_code') {
                $rows[] = self::row(
                    'Component',
                    '—',
                    self::componentNameFromCode(is_string($value) ? $value : null),
                    true,
                );

                continue;
            }

            if ($key === 'employee_component_id') {
                $rows[] = self::row(
                    'Component',
                    '—',
                    self::componentNameFromEmployeeComponentId((int) $value),
                    true,
                );

                continue;
            }

            if (is_array($value)) {
                $rows[] = self::row(
                    self::FIELD_LABELS[$key] ?? self::label((string) $key),
                    '—',
                    count($value).' fields',
                    true,
                );

                continue;
            }

            $current = '—';
            if ($subject instanceof Model && $subject->getAttribute($key) !== null) {
                $current = self::display($subject->getAttribute($key));
            }

            $requested = self::display($value);
            $rows[] = self::row(
                self::FIELD_LABELS[$key] ?? self::label((string) $key),
                $current,
                $requested,
                $current !== $requested,
            );
        }

        if (($payload['operation'] ?? null) === 'UPDATE_STAFF_CATEGORY') {
            $hasReason = false;
            foreach ($rows as $row) {
                if ($row['field'] === 'Reason') {
                    $hasReason = true;
                    break;
                }
            }

            if (! $hasReason) {
                $reason = self::staffCategoryReason($request, $payload);
                if ($reason !== null) {
                    $rows[] = self::row('Reason', '—', $reason, true);
                }
            }
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $payload */
    private static function staffCategoryReason(ApprovalRequest $request, array $payload): ?string
    {
        $reason = $payload['reason'] ?? null;
        if (is_string($reason) && trim($reason) !== '') {
            return trim($reason);
        }

        $siblings = ApprovalRequest::query()
            ->where('subject_type', $request->subject_type)
            ->where('subject_id', $request->subject_id)
            ->where('requested_by', $request->requested_by)
            ->where('id', '!=', $request->id)
            ->where('requested_at', $request->requested_at)
            ->get();

        foreach ($siblings as $sibling) {
            $other = $sibling->payload ?? [];
            if (($other['operation'] ?? null) !== 'SET_COMPENSATION') {
                continue;
            }

            $changeReason = $other['change_reason'] ?? null;
            if (is_string($changeReason) && trim($changeReason) !== '') {
                return trim($changeReason);
            }
        }

        return null;
    }

    /**
     * @return array{employee: string, hidden: ?string, changes: list<array{field: string, old: string, new: string}>}
     */
    public static function listSummary(ApprovalRequest $request, bool $revealBankAccount, bool $hideCompensation): array
    {
        if ($hideCompensation) {
            return [
                'employee' => self::employeeName($request),
                'hidden' => 'Compensation change (hidden)',
                'changes' => [],
            ];
        }

        $data = [];
        $metadata = [];
        foreach (self::rows($request, $revealBankAccount) as $row) {
            if ($row['field'] === 'Operation' || ! $row['changed']) {
                continue;
            }

            $change = [
                'field' => $row['field'],
                'old' => $row['current'],
                'new' => $row['requested'],
            ];

            if (self::isCannedReason($change)) {
                continue;
            }

            if (self::isRequestMetadata($change['field'])) {
                $metadata[] = $change;
            } else {
                $data[] = $change;
            }
        }

        $changes = $data !== [] ? $data : $metadata;
        $operation = $request->payload['operation'] ?? null;
        if ($operation === 'UPDATE_STAFF_CATEGORY') {
            $changes = self::staffCategoryListChanges($data);
        } elseif (in_array($operation, ['SET_COMPENSATION', 'ADD_COMPONENT', 'CHANGE_COMPONENT', 'END_COMPONENT'], true)) {
            $changes = array_values(array_filter(
                $data,
                fn (array $item) => ! in_array($item['field'], [
                    'Effective from',
                    'Effective on',
                    'Effective date',
                    'Effective to',
                    'Change reason',
                    'Reason',
                ], true),
            ));
        }

        return [
            'employee' => self::employeeName($request),
            'hidden' => null,
            'changes' => $changes,
        ];
    }

    /**
     * @param  list<array{field: string, old: string, new: string}>  $data
     * @return list<array{field: string, old: string, new: string}>
     */
    private static function staffCategoryListChanges(array $data): array
    {
        $changes = [];
        foreach ($data as $item) {
            if (in_array($item['field'], ['Effective from', 'Effective on', 'Effective date', 'Effective to'], true)) {
                continue;
            }
            $changes[] = $item;
        }

        return $changes;
    }

    /** @param  array{field: string, old: string, new: string}  $change */
    private static function isCannedReason(array $change): bool
    {
        return $change['field'] === 'Reason' && in_array($change['new'], [
            'Personal details update',
            'Confirmation',
            'Suspension',
            'Reinstatement',
            'Transfer to sister company',
        ], true);
    }

    private static function isRequestMetadata(string $field): bool
    {
        return in_array($field, [
            'Reason',
            'Remarks',
            'Effective from',
            'Effective on',
            'Last working day',
            'Change reason',
        ], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function salaryAdvanceRows(array $payload): array
    {
        $rows = [
            self::row('Amount', '—', self::display($payload['amount'] ?? null), true),
        ];

        $reason = $payload['reason'] ?? null;
        if ($reason !== null && $reason !== '') {
            $rows[] = self::row('Reason', '—', self::display($reason), true);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function salaryAdvanceGroupRows(array $payload): array
    {
        return [
            self::row('Group', '—', self::display($payload['name'] ?? null), true),
            self::row('Code', '—', self::display($payload['code'] ?? null), true),
            self::row('Employees', '—', self::display($payload['line_count'] ?? null), true),
            self::row('Total amount', '—', self::display($payload['total_amount'] ?? null), true),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function loanRows(array $payload): array
    {
        $rows = [
            self::row('Amount', '—', self::display($payload['amount'] ?? null), true),
        ];

        if (array_key_exists('instalments', $payload) && $payload['instalments'] !== null && $payload['instalments'] !== '') {
            $rows[] = self::row('Instalments', '—', self::display($payload['instalments']), true);
        }

        if (array_key_exists('first_month', $payload) && $payload['first_month'] !== null && $payload['first_month'] !== '') {
            $rows[] = self::row('First month', '—', self::display($payload['first_month']), true);
        }

        $reason = $payload['reason'] ?? null;
        if ($reason !== null && $reason !== '') {
            $rows[] = self::row('Reason', '—', self::display($reason), true);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function payRunOverrideRows(array $payload): array
    {
        $code = is_string($payload['component_code'] ?? null) ? $payload['component_code'] : null;
        $component = is_string($payload['component_name'] ?? null) && $payload['component_name'] !== ''
            ? (string) $payload['component_name']
            : self::componentNameFromCode($code);

        $oldAmount = $payload['old_amount'] ?? null;
        if ($oldAmount === null || $oldAmount === '') {
            $oldAmount = self::currentPayRunLineAmount($payload);
        }

        return [
            self::row($component, (string) MoneyDisplay::format(self::display($oldAmount)), (string) MoneyDisplay::format(self::display($payload['amount'] ?? null)), true),
            self::row('Reason', '—', self::display($payload['reason'] ?? null), true),
        ];
    }

    private static function componentNameFromCode(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        $named = PayComponent::query()->where('code', $code)->value('name');

        return is_string($named) && $named !== '' ? $named : $code;
    }

    private static function componentNameFromEmployeeComponentId(int $id): string
    {
        if ($id < 1) {
            return '—';
        }

        $component = EmployeeComponent::query()->with('payComponent')->find($id);
        $name = $component?->payComponent?->name;
        if (is_string($name) && $name !== '') {
            return $name;
        }

        $code = $component?->payComponent?->code;

        return is_string($code) && $code !== '' ? $code : '—';
    }

    /** @param  array<string, mixed>  $payload */
    private static function currentPayRunLineAmount(array $payload): ?string
    {
        $payRunId = isset($payload['pay_run_id']) ? (int) $payload['pay_run_id'] : 0;
        $employmentId = isset($payload['employment_id']) ? (int) $payload['employment_id'] : 0;
        $code = is_string($payload['component_code'] ?? null) ? $payload['component_code'] : null;
        if ($payRunId < 1 || $employmentId < 1 || $code === null || $code === '') {
            return null;
        }

        $amount = PayRunLine::query()
            ->where('code', $code)
            ->whereHas('payRunEmployee', function ($query) use ($payRunId, $employmentId): void {
                $query->where('pay_run_id', $payRunId)->where('employment_id', $employmentId);
            })
            ->value('amount');

        return $amount !== null ? number_format((float) $amount, 2, '.', '') : null;
    }

    private static function employeeName(ApprovalRequest $request): string
    {
        $employment = null;
        if ($request->subject_type === Employment::class && $request->subject_id) {
            $employment = Employment::query()->with('person')->find($request->subject_id);
        } elseif ($request->subject_type === AttendanceAdjustment::class && $request->subject_id) {
            $adjustment = AttendanceAdjustment::withoutGlobalScopes()
                ->with('employment.person')
                ->find($request->subject_id);
            $employment = $adjustment?->employment;
        } elseif ($request->employment_id) {
            $employment = Employment::query()->with('person')->find($request->employment_id);
        }

        if ($employment === null) {
            return '—';
        }

        $name = $employment->person?->name_with_initials
            ?? $employment->person?->displayCallingName()
            ?? '';
        $name = is_string($name) ? trim($name) : '';
        $no = trim((string) $employment->employee_no);

        if ($no !== '' && $name !== '') {
            return $no.' · '.$name;
        }

        if ($name !== '') {
            return $name;
        }

        return $no !== '' ? $no : '—';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function attendanceAdjustmentRows(array $payload): array
    {
        $typeRaw = is_string($payload['type'] ?? null) ? $payload['type'] : '';

        $oldTime = self::displayDateTime($payload['old_time'] ?? null);
        $newTime = self::displayDateTime($payload['time'] ?? null);

        if ($typeRaw === AdjustmentType::VOID_PUNCH->value) {
            $newTime = 'Removed';
            if ($oldTime === '—' && isset($payload['time'])) {
                $oldTime = self::displayDateTime($payload['time']);
            }
        }

        $rows = [
            self::row('Date and time', $oldTime, $newTime, true),
        ];

        if (in_array($typeRaw, [AdjustmentType::MOVE_PUNCH->value, AdjustmentType::UNDO_MOVE->value], true)) {
            $rows = [
                self::row('Punch time', $oldTime, $newTime, false),
                self::row('Work date', self::display($payload['old_work_date'] ?? null), self::display($payload['new_work_date'] ?? null), true),
            ];
        }

        $reason = $payload['reason'] ?? null;
        if ($reason !== null && $reason !== '') {
            $rows[] = self::row('Reason', '—', self::display($reason), true);
        }

        return $rows;
    }

    private static function displayDateTime(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            return CarbonImmutable::parse($value, config('app.timezone'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return is_scalar($value) ? (string) $value : '—';
        }
    }

    /**
     * @param  array<string, mixed>  $requested
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function personDiffRows(Employment $employment, array $requested): array
    {
        $person = $employment->person()->with('addresses')->first();
        if ($person === null) {
            return [];
        }

        $rows = [];

        foreach ($requested as $field => $value) {
            if (in_array($field, ['last_name', 'middle_name'], true)) {
                continue;
            }

            if ($field === 'addresses' && is_array($value)) {
                $currentAddresses = $person->addresses
                    ->map(fn ($a) => trim(($a->line1 ?? '').', '.($a->city ?? ''), ' ,'))
                    ->filter()
                    ->implode('; ');
                $requestedAddresses = collect($value)
                    ->map(fn ($a) => trim(($a['line1'] ?? '').', '.($a['city'] ?? ''), ' ,'))
                    ->filter()
                    ->implode('; ');
                $currentDisplay = $currentAddresses !== '' ? $currentAddresses : '—';
                $requestedDisplay = $requestedAddresses !== '' ? $requestedAddresses : '—';
                if ($currentDisplay === $requestedDisplay) {
                    continue;
                }
                $rows[] = self::row('Addresses', $currentDisplay, $requestedDisplay, true);

                continue;
            }

            $currentRaw = $person->getAttribute($field);
            $currentDisplay = self::display($currentRaw);
            $requestedDisplay = self::display($value);
            if (self::normaliseComparable($currentRaw) === self::normaliseComparable($value)) {
                continue;
            }

            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                $currentDisplay,
                $requestedDisplay,
                true,
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function contactRows(Employment $employment, array $contact): array
    {
        $current = null;
        if (isset($contact['id']) && $contact['id'] !== null && $contact['id'] !== '') {
            $current = PersonContact::query()
                ->where('person_id', $employment->person_id)
                ->find((int) $contact['id']);
        }

        $rows = [];
        foreach (['type' => 'Contact type', 'value' => 'Contact', 'is_primary' => 'Primary contact'] as $field => $label) {
            if (! array_key_exists($field, $contact)) {
                continue;
            }

            $currentRaw = $current?->getAttribute($field);
            $requested = $contact[$field];
            if ($current !== null && self::normaliseComparable($currentRaw) === self::normaliseComparable($requested)) {
                continue;
            }

            $rows[] = self::row($label, $current === null ? '—' : self::display($currentRaw), self::display($requested), true);
        }

        return $rows;
    }

    /**
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function removeContactRows(Employment $employment, int $contactId): array
    {
        $contact = PersonContact::query()
            ->where('person_id', $employment->person_id)
            ->find($contactId);
        $current = $contact === null
            ? '—'
            : trim(self::display($contact->type).' '.$contact->value);

        return [self::row('Contact', $current, 'Removed', true)];
    }

    /**
     * @param  array<string, mixed>  $child
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function childRows(Employment $employment, string $kind, array $child): array
    {
        $current = null;
        $class = self::childClass($kind);
        if ($class !== null && isset($child['id']) && $child['id'] !== null && $child['id'] !== '') {
            $current = $class::query()
                ->where('person_id', $employment->person_id)
                ->find((int) $child['id']);
        }

        $rows = [];
        foreach ($child as $field => $requested) {
            if ($field === 'id') {
                continue;
            }

            $currentRaw = $current?->getAttribute($field);
            if ($current !== null && self::normaliseComparable($currentRaw) === self::normaliseComparable($requested)) {
                continue;
            }

            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                $current === null ? '—' : self::display($currentRaw),
                self::display($requested),
                true,
            );
        }

        return $rows;
    }

    /**
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function removeChildRows(Employment $employment, string $kind, int $id): array
    {
        $class = self::childClass($kind);
        $current = $class === null
            ? null
            : $class::query()->where('person_id', $employment->person_id)->find($id);
        $summary = '—';
        if ($current !== null) {
            $summary = (string) ($current->name ?? $current->title ?? $current->employer ?? '—');
        }

        return [self::row(self::childLabel($kind), $summary, 'Removed', true)];
    }

    /**
     * @param  array<string, mixed>  $classification
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function classificationRows(Employment $employment, array $classification): array
    {
        $rows = [];
        if (array_key_exists('type', $classification)) {
            $currentRaw = $employment->type instanceof \BackedEnum ? $employment->type->value : (string) $employment->type;
            $requestedRaw = (string) $classification['type'];
            if ($currentRaw !== $requestedRaw) {
                $rows[] = self::row('Type', self::label($currentRaw), self::label($requestedRaw), true);
            }
        }

        if (array_key_exists('employee_category_id', $classification)) {
            $currentName = $employment->employee_category_id === null
                ? '—'
                : (EmployeeCategory::query()->find($employment->employee_category_id)?->name ?? (string) $employment->employee_category_id);
            $requestedId = $classification['employee_category_id'];
            $requestedName = $requestedId === null || $requestedId === ''
                ? '—'
                : (EmployeeCategory::query()->find((int) $requestedId)?->name ?? (string) $requestedId);
            if ($currentName !== $requestedName) {
                $rows[] = self::row('Employee category', $currentName, $requestedName, true);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $flags
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function flagRows(Employment $employment, array $flags): array
    {
        $rows = [];
        foreach ($flags as $field => $requested) {
            $currentRaw = $employment->getAttribute($field);
            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                self::display($currentRaw),
                self::display($requested),
                self::normaliseComparable($currentRaw) !== self::normaliseComparable($requested),
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function timeProfileDiffRows(Employment $employment, array $profile): array
    {
        $from = is_string($profile['effective_from'] ?? null) ? $profile['effective_from'] : null;
        $profiles = app(TimeProfileService::class);
        $current = $from === null ? null : $profiles->on($employment, $from);
        $current?->loadMissing('shift');
        $resolved = $current === null ? null : $profiles->resolve($employment, $current);

        $rows = [];

        if ($from !== null) {
            $rows[] = self::row('Effective from', '—', $from, true);
        }

        foreach ($profile as $field => $requested) {
            if ($field === 'effective_from' || $field === 'times') {
                continue;
            }

            $currentDisplay = match ($field) {
                'shift_id' => self::shiftLabel($current?->shift_id),
                'ot_mode' => $resolved['ot_mode']->value ?? self::otModeLabel($current?->ot_mode),
                'late_deduction' => self::triStateLabel($resolved['late_deduction'] ?? $current?->late_deduction),
                'evening_late' => self::triStateLabel($resolved['evening_late'] ?? $current?->evening_late),
                'break_available' => self::triStateLabel($current?->break_available ?? (($resolved['breaks'] ?? []) !== [])),
                'attendance_mode' => self::display($current?->attendance_mode),
                default => self::display($current?->getAttribute($field)),
            };

            $requestedDisplay = match ($field) {
                'shift_id' => self::shiftLabel($requested),
                'ot_mode' => self::requestedOtModeLabel($employment, $requested),
                'late_deduction' => self::requestedBoolLabel($employment, $requested, 'late_deduction'),
                'evening_late' => self::requestedBoolLabel($employment, $requested, 'evening_late'),
                'break_available' => self::requestedBoolLabel($employment, $requested, 'break_available'),
                default => self::display($requested),
            };

            if ($currentDisplay === $requestedDisplay) {
                continue;
            }

            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                $currentDisplay,
                $requestedDisplay,
                true,
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function employmentDetailsDiffRows(Employment $employment, array $details): array
    {
        $rows = [];

        foreach ($details as $field => $requested) {
            $currentRaw = $employment->getAttribute($field);
            if (self::normaliseComparable($currentRaw) === self::normaliseComparable($requested)) {
                continue;
            }

            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                self::display($currentRaw),
                self::display($requested),
                true,
            );
        }

        return $rows;
    }

    private static function shiftLabel(mixed $shiftId): string
    {
        if ($shiftId === null || $shiftId === '') {
            return '—';
        }

        $shift = Shift::query()->find((int) $shiftId);

        return $shift === null
            ? (string) $shiftId
            : trim($shift->code.' — '.$shift->name);
    }

    private static function requestedOtModeLabel(Employment $employment, mixed $value): string
    {
        if ($value === null || $value === '' || $value === 'DEFAULT') {
            $employment->loadMissing('employeeCategory');

            return app(TimeProfileService::class)->categoryOtMode($employment->employeeCategory)->value;
        }

        return self::otModeLabel($value);
    }

    private static function requestedBoolLabel(Employment $employment, mixed $value, string $field): string
    {
        if ($value === null || $value === '' || $value === 'DEFAULT') {
            $employment->loadMissing(['employeeCategory.breaks']);
            if ($field === 'late_deduction') {
                return ($employment->employeeCategory?->late_deduction ?? false) ? 'Yes' : 'No';
            }
            if ($field === 'evening_late') {
                return ($employment->employeeCategory?->evening_late ?? true) ? 'Yes' : 'No';
            }

            return 'Yes';
        }

        return self::triStateLabel($value);
    }

    private static function otModeLabel(mixed $value): string
    {
        if ($value === null || $value === '' || $value === 'DEFAULT') {
            return OtMode::NONE->value;
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return strtoupper((string) $value);
    }

    private static function triStateLabel(mixed $value): string
    {
        if ($value === null || $value === '' || $value === 'DEFAULT') {
            return 'Yes';
        }

        if ($value === true || $value === 1 || $value === '1' || $value === 'YES') {
            return 'Yes';
        }

        if ($value === false || $value === 0 || $value === '0' || $value === 'NO') {
            return 'No';
        }

        return self::display($value);
    }

    /**
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function staffCategoryRows(Employment $employment, mixed $requestedId): array
    {
        $employment->loadMissing('staffWorkCategory');
        $current = $employment->staffWorkCategory?->name ?? '—';
        $requested = $requestedId === null || $requestedId === ''
            ? '—'
            : (StaffWorkCategory::query()->find((int) $requestedId)?->name ?? (string) $requestedId);

        return [self::row('Employment Regulations', $current, $requested, $current !== $requested)];
    }

    /**
     * @param  array<string, mixed>  $account
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function bankRows(Employment $employment, array $account, bool $revealAccount): array
    {
        $on = is_string($account['effective_from'] ?? null) ? $account['effective_from'] : null;
        $current = $on === null ? null : app(BankAccountService::class)->on($employment, $on);

        $fields = ['effective_from', 'is_cash', 'bank_id', 'bank_branch_id', 'account_no', 'account_name'];
        $rows = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field, $account) && $current === null) {
                continue;
            }

            $currentRaw = $current?->getAttribute($field);
            $requested = $account[$field] ?? null;
            $changed = self::normaliseComparable($currentRaw) !== self::normaliseComparable($requested);
            if (! $changed && $current !== null) {
                continue;
            }

            $currentDisplay = self::bankFieldDisplay($field, $currentRaw, $revealAccount);
            $requestedDisplay = self::bankFieldDisplay($field, $requested, $revealAccount);
            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label($field),
                $current === null ? '—' : $currentDisplay,
                $requestedDisplay,
                $changed || $current === null,
            );
        }

        return $rows;
    }

    private static function bankFieldDisplay(string $field, mixed $value, bool $revealAccount): string
    {
        if ($field === 'account_no' && ! $revealAccount && $value !== null && $value !== '') {
            return 'Hidden';
        }

        if ($field === 'bank_id' && $value !== null && $value !== '') {
            return Bank::query()->find((int) $value)?->name ?? (string) $value;
        }

        if ($field === 'bank_branch_id' && $value !== null && $value !== '') {
            return BankBranch::query()->find((int) $value)?->name ?? (string) $value;
        }

        return self::display($value);
    }

    /** @return class-string<Model>|null */
    private static function childClass(string $kind): ?string
    {
        return match ($kind) {
            'emergency' => PersonEmergencyContact::class,
            'dependent' => PersonDependent::class,
            'qualification' => PersonQualification::class,
            'experience' => PersonExperience::class,
            default => null,
        };
    }

    private static function childLabel(string $kind): string
    {
        return match ($kind) {
            'emergency' => 'Emergency contact',
            'dependent' => 'Dependent',
            'qualification' => 'Qualification',
            'experience' => 'Experience',
            default => 'Personal record',
        };
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function assignmentDiffRows(Employment $employment, array $changes, ?string $from): array
    {
        $assignment = $from !== null
            ? $employment->assignmentOn($from)
            : $employment->currentAssignment();

        $rows = [];
        foreach ($changes as $field => $requested) {
            $currentRaw = $assignment?->getAttribute($field);
            $currentDisplay = self::formatAssignmentValue((string) $field, $currentRaw);
            $requestedDisplay = self::formatAssignmentValue((string) $field, $requested);
            $rows[] = self::row(
                self::FIELD_LABELS[$field] ?? self::label((string) $field),
                $currentDisplay,
                $requestedDisplay,
                self::normaliseComparable($currentRaw) !== self::normaliseComparable($requested),
            );
        }

        return $rows;
    }

    private static function formatAssignmentValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $id = is_numeric($value) ? (int) $value : null;
        if ($id === null) {
            return self::display($value);
        }

        return match ($field) {
            'org_unit_id' => OrgUnit::query()->find($id)?->name ?? (string) $id,
            'designation_id' => Designation::query()->find($id)?->name ?? (string) $id,
            'grade_id' => (string) $id,
            'location_id' => Location::query()->find($id)?->name ?? (string) $id,
            'manager_employment_id' => Employment::query()->with('person')->find($id)?->person?->name_with_initials
                ?? (string) $id,
            default => self::display($value),
        };
    }

    private static function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value instanceof \BackedEnum) {
            return self::label((string) $value->value);
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->toDateString();
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            try {
                return CarbonImmutable::parse($value)->toDateString();
            } catch (\Throwable) {
                return $value;
            }
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return 'complex value';
    }

    private static function normaliseComparable(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->toDateString();
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            try {
                return CarbonImmutable::parse($value)->toDateString();
            } catch (\Throwable) {
                return trim($value);
            }
        }

        if (is_scalar($value)) {
            return trim((string) $value);
        }

        return md5(json_encode($value) ?: '');
    }

    private static function label(string $key): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $key)));
    }

    /**
     * One review row: component name, old amount, new amount.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function componentChangeRows(array $payload): array
    {
        $operation = (string) ($payload['operation'] ?? '');
        $component = null;
        $name = 'Component';

        if (isset($payload['employee_component_id']) && is_numeric($payload['employee_component_id'])) {
            $component = EmployeeComponent::query()->with('payComponent')->find((int) $payload['employee_component_id']);
            $named = $component?->payComponent?->name;
            if (is_string($named) && $named !== '') {
                $name = $named;
            }
        } elseif (is_string($payload['component_code'] ?? null)) {
            $name = self::componentNameFromCode($payload['component_code']);
        }

        $oldAmount = $payload['old_amount'] ?? $component?->amount;
        $newAmount = $payload['amount'] ?? null;

        if ($operation === 'ADD_COMPONENT') {
            $oldAmount = null;
        } elseif ($operation === 'END_COMPONENT') {
            $newAmount = null;
        }

        $current = self::moneyDisplay($oldAmount);
        $requested = self::moneyDisplay($newAmount);

        return [
            self::row($name, $current, $requested, $current !== $requested),
        ];
    }

    private static function moneyDisplay(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (! is_numeric($value)) {
            return self::display($value);
        }

        return number_format((float) $value, 2, '.', ',');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, current: string, requested: string, changed: bool}>
     */
    private static function setCompensationDiffRows(Employment $employment, array $payload): array
    {
        $from = is_string($payload['from'] ?? null) ? $payload['from'] : null;
        $current = $from !== null
            ? app(CompensationService::class)->on($employment, $from)
            : null;

        $currentByKey = [
            'from' => $current?->effective_from,
            'basic_salary' => $current?->basic_salary,
            'ot_rate_mode' => $current?->ot_rate_mode,
            'ot_rate' => $current?->ot_rate,
            'attendance_tier_code' => $current?->attendance_tier_code,
            'change_reason' => $current?->change_reason,
        ];

        $rows = [];
        foreach (['from', 'basic_salary', 'ot_rate_mode', 'ot_rate', 'attendance_tier_code', 'change_reason'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $requested = $payload[$key];
            if ($key === 'ot_rate_mode' && is_string($requested)) {
                try {
                    $requested = OtRateMode::from($requested);
                } catch (\ValueError) {
                    // keep raw string
                }
            }

            $currentValue = self::display($currentByKey[$key] ?? null);
            $requestedValue = self::display($requested);
            if ($current !== null && $currentValue === $requestedValue) {
                continue;
            }

            $rows[] = self::row(
                self::FIELD_LABELS[$key] ?? self::label($key),
                $currentValue,
                $requestedValue,
                $currentValue !== $requestedValue,
            );
        }

        return $rows;
    }

    /** @return array{field: string, current: string, requested: string, changed: bool} */
    private static function row(string $field, string $current, string $requested, bool $changed): array
    {
        return [
            'field' => $field,
            'current' => (string) MoneyDisplay::field($field, $current),
            'requested' => (string) MoneyDisplay::field($field, $requested),
            'changed' => $changed,
        ];
    }
}
