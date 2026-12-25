<?php

namespace Modules\CoreHr\Services;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\DeviceGroup;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\AddressType;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Enums\Gender;
use Modules\CoreHr\Enums\MaritalStatus;
use Modules\CoreHr\Exceptions\InvalidEmployeeField;
use Modules\CoreHr\Livewire\HireWizard;
use Modules\CoreHr\Models\Bank;
use Modules\CoreHr\Models\BankBranch;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\EmployeeFieldCatalog;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Organisation\Services\StaffWorkCategoryService;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;

final class EmployeeFieldImportService
{
    public function __construct(
        private readonly EmployeeFieldCatalog $catalog,
        private readonly EmployeeFieldExportService $export,
        private readonly PersonService $persons,
        private readonly EmploymentService $employments,
        private readonly StaffWorkCategoryService $staffCategories,
        private readonly BankAccountService $banks,
        private readonly CompensationService $compensation,
        private readonly TimeProfileService $timeProfiles,
        private readonly EnrolmentService $enrolments,
    ) {}

    /**
     * @param  list<string>|string  $fieldKeys
     * @param  list<array{row: int, employee_no: string, value?: string, data?: array<string, string>}>  $rows
     * @return array{success_count: int, error_count: int, skipped_count: int, errors: list<string>, updated: list<string>}
     */
    public function process(
        Company $company,
        array|string $fieldKeys,
        array $rows,
        User $user,
        ?string $effectiveFrom = null,
    ): array {
        $keys = is_array($fieldKeys) ? $fieldKeys : [$fieldKeys];
        $fields = $this->requireUploadFields($keys, $user);
        $needsDate = collect($fields)->contains(fn (array $field) => $field['needs_effective_from']);

        if ($needsDate && ($effectiveFrom === null || trim($effectiveFrom) === '')) {
            throw new InvalidEmployeeField('Select the effective from date.');
        }

        $asOf = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $successCount = 0;
        $errorCount = 0;
        $skippedCount = 0;
        $errors = [];
        $updated = [];
        $legacySingle = count($fields) === 1;

        foreach ($rows as $entry) {
            $rowNumber = $entry['row'];
            $employeeNo = trim($entry['employee_no']);
            $data = $entry['data'] ?? [];
            $legacyValue = array_key_exists('value', $entry) ? trim((string) $entry['value']) : null;

            try {
                if ($employeeNo === '') {
                    throw new InvalidEmployeeField('Employee number is required.');
                }

                $employment = Employment::query()
                    ->where('company_id', $company->id)
                    ->where('employee_no', $employeeNo)
                    ->where('status', EmploymentStatus::ACTIVE)
                    ->where('hrmis_active', true)
                    ->first();

                if ($employment === null) {
                    throw new InvalidEmployeeField('Unknown employee number.');
                }

                $pending = [];
                foreach ($fields as $fieldKey => $field) {
                    $value = $this->rowValue($data, $field, $legacySingle, $legacyValue);

                    if ($value === '') {
                        $skippedCount++;

                        continue;
                    }

                    if (str_starts_with($value, '=')) {
                        throw new InvalidEmployeeField($field['label'].' still contains a formula. Paste values and upload again.');
                    }

                    if (preg_match('/^#(N\/A|REF!|VALUE!|DIV\/0!|NAME\?|NULL!|GETTING_DATA)$/', $value) === 1) {
                        throw new InvalidEmployeeField($field['label'].' has an Excel error.');
                    }

                    $currentValue = $this->export->currentValue($employment, $fieldKey, $user);
                    if ($this->sameValue($currentValue, $value)) {
                        $skippedCount++;

                        continue;
                    }

                    $pending[$fieldKey] = $value;
                }

                if ($pending === []) {
                    continue;
                }

                $rowFrom = $this->effectiveFromOnOrAfterHire($employment, $effectiveFrom);

                DB::transaction(function () use ($employment, $pending, $rowFrom, $asOf) {
                    $this->applyPending($employment, $pending, $rowFrom, $asOf);
                });

                $successCount += count($pending);
                $updated[] = $employeeNo;
            } catch (DomainException|ValidationException|\InvalidArgumentException $e) {
                $errorCount++;
                $message = $e instanceof ValidationException
                    ? collect($e->errors())->flatten()->first() ?? $e->getMessage()
                    : $e->getMessage();
                $errors[] = "Row {$rowNumber}: ".$message;
            } catch (\Throwable $e) {
                $errorCount++;
                $errors[] = "Row {$rowNumber}: ".$e->getMessage();
            }
        }

        return [
            'success_count' => $successCount,
            'error_count' => $errorCount,
            'skipped_count' => $skippedCount,
            'errors' => $errors,
            'updated' => $updated,
        ];
    }

    /**
     * @param  list<string>  $fieldKeys
     * @return array<string, array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }>
     */
    private function requireUploadFields(array $fieldKeys, User $user): array
    {
        $keys = array_values(array_unique(array_filter($fieldKeys, fn ($key) => is_string($key) && $key !== '')));
        if ($keys === []) {
            throw new InvalidEmployeeField('Select a field you can upload.');
        }

        $fields = [];
        foreach ($keys as $fieldKey) {
            $field = $this->catalog->field($fieldKey, $user, true);
            if ($field === null) {
                throw new InvalidEmployeeField('Select a field you can upload.');
            }
            $fields[$fieldKey] = $field;
        }

        return $fields;
    }

    /**
     * @param  array<string, string>  $data
     * @param  array{key: string, label: string, value_heading: string}  $field
     */
    private function rowValue(array $data, array $field, bool $legacySingle, ?string $legacyValue): string
    {
        if ($legacyValue !== null) {
            return trim($legacyValue);
        }

        if ($legacySingle) {
            foreach (['data', 'amount'] as $legacyKey) {
                if (array_key_exists($legacyKey, $data)) {
                    return trim($data[$legacyKey]);
                }
            }
        }

        foreach ($this->headingKeys($field) as $headingKey) {
            if (array_key_exists($headingKey, $data)) {
                return trim($data[$headingKey]);
            }
        }

        return '';
    }

    /**
     * @param  array{key: string, label: string}  $field
     * @return list<string>
     */
    private function headingKeys(array $field): array
    {
        return array_values(array_unique([
            Str::slug($field['label'], '_'),
            str_replace('.', '_', $field['key']),
            $field['key'],
        ]));
    }

    /**
     * @param  array<string, string>  $pending
     */
    private function applyPending(Employment $employment, array $pending, ?string $effectiveFrom, string $asOf): void
    {
        $handled = [];

        foreach (array_keys($pending) as $fieldKey) {
            if (isset($handled[$fieldKey])) {
                continue;
            }

            $employment->refresh();
            $employment->load(['person.contacts', 'person.addresses', 'person.emergencyContacts']);

            if (in_array($fieldKey, ['address_line_1', 'city'], true)) {
                $this->upsertAddressValues(
                    $employment,
                    $pending['address_line_1'] ?? null,
                    $pending['city'] ?? null,
                );
                $handled['address_line_1'] = true;
                $handled['city'] = true;

                continue;
            }

            if (str_starts_with($fieldKey, 'emergency_')) {
                $this->upsertEmergencyValues($employment, $pending);
                foreach (['emergency_name', 'emergency_relationship', 'emergency_phone', 'emergency_address'] as $emergencyKey) {
                    $handled[$emergencyKey] = true;
                }

                continue;
            }

            if (in_array($fieldKey, ['is_cash', 'bank', 'bank_branch', 'account_no'], true)) {
                $this->changeBankValues($employment, $pending, (string) $effectiveFrom, $asOf);
                foreach (['is_cash', 'bank', 'bank_branch', 'account_no'] as $bankKey) {
                    $handled[$bankKey] = true;
                }

                continue;
            }

            $this->apply($employment, $fieldKey, $pending[$fieldKey], $effectiveFrom, $asOf);
            $handled[$fieldKey] = true;
        }
    }

    private function upsertAddressValues(Employment $employment, ?string $line1, ?string $city): void
    {
        $address = $employment->person->addresses->first(
            fn ($row) => ($row->type instanceof AddressType ? $row->type : AddressType::tryFrom((string) $row->type)) === AddressType::PERMANENT
        );

        $nextLine1 = $line1 ?? (string) ($address?->line1 ?? '');
        $nextCity = $city ?? (string) ($address?->city ?? '');
        if ($nextLine1 === '' || $nextCity === '') {
            throw new InvalidEmployeeField('Address and city are both required.');
        }

        $this->persons->update($employment->person, [
            'addresses' => [[
                'type' => AddressType::PERMANENT->value,
                'line1' => $nextLine1,
                'line2' => $address?->line2,
                'city' => $nextCity,
                'district' => $address?->district,
                'postal_code' => $address?->postal_code,
            ]],
        ]);
    }

    /** @param  array<string, string>  $pending */
    private function upsertEmergencyValues(Employment $employment, array $pending): void
    {
        $existing = $employment->person->emergencyContacts->sortBy('id')->first();
        $payload = [
            'id' => $existing?->id,
            'name' => $pending['emergency_name'] ?? (string) ($existing?->name ?? ''),
            'relationship' => $pending['emergency_relationship'] ?? (string) ($existing?->relationship ?? ''),
            'phone' => $pending['emergency_phone'] ?? (string) ($existing?->phone ?? ''),
            'address' => $pending['emergency_address'] ?? (string) ($existing?->address ?? ''),
        ];

        if ($payload['name'] === '' || $payload['relationship'] === '' || $payload['phone'] === '') {
            throw new InvalidEmployeeField('Emergency contact name, relationship and phone are required.');
        }

        $this->persons->upsertChild($employment->person, 'emergency', $payload);
    }

    private function apply(
        Employment $employment,
        string $fieldKey,
        string $value,
        ?string $effectiveFrom,
        string $asOf,
    ): void {
        $employment->loadMissing(['person.contacts', 'person.addresses', 'person.emergencyContacts']);

        if ($this->catalog->isPayComponent($fieldKey)) {
            $this->applyComponent($employment, (string) $this->catalog->payComponentCode($fieldKey), $value, (string) $effectiveFrom);

            return;
        }

        match ($fieldKey) {
            'nic', 'passport_no', 'full_name', 'name_with_initials', 'calling_name',
            'first_name', 'middle_name', 'last_name', 'date_of_birth', 'nationality',
            'driving_licence_no', 'region', 'landline_no', 'office_no', 'province',
            'electorate_district', 'gn_division', 'distance_km' => $this->persons->update(
                $employment->person,
                [$fieldKey => $value],
            ),
            'gender' => $this->persons->update($employment->person, ['gender' => $this->enumValue(Gender::class, $value, 'Gender')]),
            'marital_status' => $this->persons->update($employment->person, ['marital_status' => $this->enumValue(MaritalStatus::class, $value, 'Marital status')]),
            'arrive_work_from' => $this->persons->update($employment->person, ['arrive_work_from' => $this->arriveFrom($value)]),
            'mobile' => $this->upsertContact($employment, ContactType::MOBILE, $value),
            'email' => $this->upsertContact($employment, ContactType::EMAIL, $value),
            'address_line_1', 'city' => $this->upsertAddress($employment, $fieldKey, $value),
            'type' => $this->employments->updateClassification($employment, [
                'type' => $this->enumValue(EmploymentType::class, $value, 'Employment type'),
                'employee_category_id' => $employment->employee_category_id,
            ]),
            'appointment_date' => $this->employments->updateAppointmentDate($employment, $value),
            'confirmation_due_date' => $this->employments->updateEmploymentDetails($employment, [
                'confirmation_due_date' => $value,
            ]),
            'epf_no' => $this->employments->updateEmploymentDetails($employment, [
                'epf_liable' => true,
                'epf_no' => $value,
            ]),
            'employee_category' => $this->employments->updateClassification($employment, [
                'type' => $employment->type,
                'employee_category_id' => $this->categoryId($value),
            ]),
            'staff_work_category' => $this->staffCategories->assign($employment, $this->staffCategory($value)),
            'department' => $this->changeOrgUnit($employment, $value, OrgUnitType::DEPARTMENT, (string) $effectiveFrom, $asOf),
            'section' => $this->changeOrgUnit($employment, $value, OrgUnitType::SECTION, (string) $effectiveFrom, $asOf),
            'subsection' => $this->changeOrgUnit($employment, $value, OrgUnitType::SUBSECTION, (string) $effectiveFrom, $asOf),
            'designation' => $this->changeDesignation($employment, $value, (string) $effectiveFrom, $asOf),
            'shift' => $this->changeTimeProfile($employment, ['shift_id' => $this->shiftId($value)], (string) $effectiveFrom, $asOf),
            'ot_mode' => $this->changeTimeProfile($employment, ['ot_mode' => $this->otMode($value)], (string) $effectiveFrom, $asOf),
            'late_deduction' => $this->changeTimeProfile($employment, ['late_deduction' => $this->lateValue($value)], (string) $effectiveFrom, $asOf),
            'hrmis_active' => $this->employments->updateModuleFlags($employment, ['hrmis_active' => $this->boolValue($value)]),
            'attendance_active' => $this->employments->updateModuleFlags(
                $employment,
                ['attendance_active' => $this->boolValue($value)],
                $effectiveFrom,
            ),
            'payroll_active' => $this->employments->updateModuleFlags($employment, ['payroll_active' => $this->boolValue($value)]),
            'hostel_available' => $this->employments->updateEmploymentDetails($employment, ['hostel_available' => $this->boolValue($value)]),
            'food_breakfast' => $this->employments->updateEmploymentDetails($employment, ['food_breakfast' => $this->boolValue($value)]),
            'food_lunch' => $this->employments->updateEmploymentDetails($employment, ['food_lunch' => $this->boolValue($value)]),
            'food_dinner' => $this->employments->updateEmploymentDetails($employment, ['food_dinner' => $this->boolValue($value)]),
            'basic_salary' => $this->changeCompensation($employment, ['basic_salary' => $this->money($value)], (string) $effectiveFrom),
            'ot_rate_mode' => $this->changeCompensation($employment, ['ot_rate_mode' => $this->enumValue(OtRateMode::class, $value, 'OT rate mode')], (string) $effectiveFrom),
            'ot_rate' => $this->changeCompensation($employment, [
                'ot_rate_mode' => OtRateMode::FIXED,
                'ot_rate' => $this->money($value),
            ], (string) $effectiveFrom),
            'attendance_tier_code' => $this->changeAttendanceTier($employment, $value, (string) $effectiveFrom),
            'is_cash', 'bank', 'bank_branch', 'account_no' => $this->changeBank($employment, $fieldKey, $value, (string) $effectiveFrom, $asOf),
            'emergency_name', 'emergency_relationship', 'emergency_phone', 'emergency_address' => $this->upsertEmergency($employment, $fieldKey, $value),
            'fingerprint_id' => $this->enrolFingerprint($employment, $value, (string) $effectiveFrom, $asOf),
            default => throw new InvalidEmployeeField('This field cannot be uploaded.'),
        };
    }

    private function upsertContact(Employment $employment, ContactType $type, string $value): void
    {
        $existing = $employment->person->contacts
            ->first(function ($row) use ($type) {
                $rowType = $row->type instanceof ContactType ? $row->type : ContactType::tryFrom((string) $row->type);

                return $rowType === $type && (bool) $row->is_primary;
            })
            ?? $employment->person->contacts->first(function ($row) use ($type) {
                $rowType = $row->type instanceof ContactType ? $row->type : ContactType::tryFrom((string) $row->type);

                return $rowType === $type;
            });

        $this->persons->upsertContact($employment->person, [
            'id' => $existing?->id,
            'type' => $type->value,
            'value' => $value,
            'is_primary' => true,
        ]);
    }

    private function upsertAddress(Employment $employment, string $fieldKey, string $value): void
    {
        $address = $employment->person->addresses->first(
            fn ($row) => ($row->type instanceof AddressType ? $row->type : AddressType::tryFrom((string) $row->type)) === AddressType::PERMANENT
        );

        $line1 = $fieldKey === 'address_line_1' ? $value : (string) ($address?->line1 ?? '');
        $city = $fieldKey === 'city' ? $value : (string) ($address?->city ?? '');
        if ($line1 === '' || $city === '') {
            throw new InvalidEmployeeField('Address and city are both required.');
        }

        $this->persons->update($employment->person, [
            'addresses' => [[
                'type' => AddressType::PERMANENT->value,
                'line1' => $line1,
                'line2' => $address?->line2,
                'city' => $city,
                'district' => $address?->district,
                'postal_code' => $address?->postal_code,
            ]],
        ]);
    }

    private function changeOrgUnit(
        Employment $employment,
        string $name,
        OrgUnitType $type,
        string $from,
        string $asOf,
    ): void {
        $assignment = $employment->assignmentOn($from) ?? $employment->assignmentOn($asOf);
        if ($assignment === null) {
            throw new InvalidEmployeeField('No assignment exists on this date.');
        }
        $assignment->loadMissing('orgUnit.parent.parent');

        $unit = $this->resolveOrgUnit($employment, $name, $type, $assignment->orgUnit);
        $this->employments->changeAssignment($employment, $from, [
            'org_unit_id' => $unit->id,
        ], 'Excel field upload');
    }

    private function resolveOrgUnit(Employment $employment, string $name, OrgUnitType $type, ?OrgUnit $current): OrgUnit
    {
        $query = OrgUnit::query()
            ->where('company_id', $employment->company_id)
            ->where('is_active', true)
            ->where('type', $type)
            ->where('name', $name);

        $matches = $query->get();
        if ($matches->count() === 1) {
            return $matches->first();
        }

        if ($matches->count() > 1 && $current !== null) {
            $preferredParentId = match ($type) {
                OrgUnitType::SECTION => $this->departmentId($current),
                OrgUnitType::SUBSECTION => $this->sectionId($current),
                default => null,
            };
            if ($preferredParentId !== null) {
                $underParent = $matches->first(fn (OrgUnit $unit) => (int) $unit->parent_id === $preferredParentId);
                if ($underParent !== null) {
                    return $underParent;
                }
            }

            throw new InvalidEmployeeField($type->value === 'SECTION' ? 'Section name is not unique.' : 'Subsection name is not unique.');
        }

        throw new InvalidEmployeeField('Unknown '.$this->orgLabel($type).' name.');
    }

    private function departmentId(OrgUnit $unit): ?int
    {
        $type = $unit->type instanceof OrgUnitType ? $unit->type : OrgUnitType::tryFrom((string) $unit->type);
        if ($type === OrgUnitType::DEPARTMENT) {
            return (int) $unit->id;
        }
        if ($type === OrgUnitType::SECTION) {
            return $unit->parent_id !== null ? (int) $unit->parent_id : null;
        }
        if ($type === OrgUnitType::SUBSECTION) {
            return $unit->parent?->parent_id !== null ? (int) $unit->parent->parent_id : null;
        }

        return null;
    }

    private function sectionId(OrgUnit $unit): ?int
    {
        $type = $unit->type instanceof OrgUnitType ? $unit->type : OrgUnitType::tryFrom((string) $unit->type);
        if ($type === OrgUnitType::SECTION) {
            return (int) $unit->id;
        }
        if ($type === OrgUnitType::SUBSECTION) {
            return $unit->parent_id !== null ? (int) $unit->parent_id : null;
        }

        return null;
    }

    private function orgLabel(OrgUnitType $type): string
    {
        return match ($type) {
            OrgUnitType::DEPARTMENT => 'department',
            OrgUnitType::SECTION => 'section',
            OrgUnitType::SUBSECTION => 'subsection',
        };
    }

    private function changeDesignation(Employment $employment, string $name, string $from, string $asOf): void
    {
        $matches = Designation::query()->where('is_active', true)->where('name', $name)->get();
        if ($matches->count() !== 1) {
            throw new InvalidEmployeeField($matches->isEmpty() ? 'Unknown designation name.' : 'Designation name is not unique.');
        }

        if ($employment->assignmentOn($from) === null && $employment->assignmentOn($asOf) === null) {
            throw new InvalidEmployeeField('No assignment exists on this date.');
        }

        $this->employments->changeAssignment($employment, $from, [
            'designation_id' => $matches->first()->id,
        ], 'Excel field upload');
    }

    /** @param  array<string, mixed>  $changes */
    private function changeTimeProfile(Employment $employment, array $changes, string $from, string $asOf): void
    {
        $current = $this->timeProfiles->on($employment, $asOf);
        if ($current === null) {
            throw new InvalidEmployeeField('No time profile exists.');
        }

        $this->timeProfiles->set($employment, array_merge([
            'effective_from' => $from,
            'shift_id' => $current->shift_id,
            'attendance_mode' => $current->attendance_mode,
            'ot_mode' => $current->ot_mode,
            'late_deduction' => $current->late_deduction,
            'evening_late' => $current->evening_late,
            'break_available' => $current->break_available,
        ], $changes));
    }

    private function changeAttendanceTier(Employment $employment, string $tierCode, string $from): void
    {
        $from = $this->compensationFrom($employment, $from);
        $this->compensation->setAttendanceTier($employment, $from, $tierCode, 'Excel field upload');
    }

    /** @param  array<string, mixed>  $changes */
    private function changeCompensation(Employment $employment, array $changes, string $from): void
    {
        $from = $this->compensationFrom($employment, $from);
        $current = $this->compensation->on($employment, $from)
            ?? $this->compensation->on($employment, CarbonImmutable::now(config('app.timezone'))->toDateString());
        if ($current === null) {
            throw new InvalidEmployeeField('No compensation exists to update.');
        }

        $mode = $changes['ot_rate_mode'] ?? $current->ot_rate_mode;
        $this->compensation->set($employment, $from, [
            'basic_salary' => $changes['basic_salary'] ?? (string) $current->basic_salary,
            'ot_rate_mode' => $mode,
            'ot_rate' => $changes['ot_rate'] ?? $current->ot_rate,
            'attendance_tier_code' => array_key_exists('attendance_tier_code', $changes)
                ? $changes['attendance_tier_code']
                : $current->attendance_tier_code,
            'change_reason' => 'Excel field upload',
        ]);
    }

    private function applyComponent(Employment $employment, string $code, string $amount, string $effectiveFrom): void
    {
        $amount = $this->money($amount);
        $hire = CarbonImmutable::parse($employment->hire_date, config('app.timezone'))->toDateString();
        $from = $effectiveFrom < $hire ? $hire : $effectiveFrom;

        $component = PayComponent::query()->where('code', $code)->where('is_active', true)->first();
        if ($component === null) {
            throw new InvalidEmployeeField('Unknown pay component.');
        }

        $overlapping = EmployeeComponent::query()
            ->where('employment_id', $employment->id)
            ->where('pay_component_id', $component->id)
            ->where(function ($query) use ($from) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $from);
            })
            ->orderBy('effective_from')
            ->get();

        if ($overlapping->isEmpty()) {
            $this->compensation->addComponent($employment, $code, $amount, $from);

            return;
        }

        $sameAmount = $overlapping->first(
            fn (EmployeeComponent $row) => bccomp(number_format((float) $row->amount, 2, '.', ''), $amount, 2) === 0
        );
        if ($sameAmount !== null) {
            return;
        }

        /** @var EmployeeComponent $primary */
        $primary = $overlapping->first(
            function (EmployeeComponent $row) use ($from) {
                $rowFrom = CarbonImmutable::parse($row->effective_from)->toDateString();

                return $rowFrom <= $from;
            }
        ) ?? $overlapping->first();

        $primaryFrom = CarbonImmutable::parse($primary->effective_from)->toDateString();
        if ($primaryFrom >= $from) {
            $primary->update([
                'amount' => $amount,
                'effective_from' => $from,
            ]);

            return;
        }

        $endOn = CarbonImmutable::parse($from)->subDay()->toDateString();
        if ($endOn < $primaryFrom) {
            $primary->update(['amount' => $amount]);

            return;
        }

        $this->compensation->endComponent($primary, $endOn);
        $this->compensation->addComponent($employment, $code, $amount, $from);
    }

    /** @return array{0: int, 1: int} */
    private function defaultBankAndBranch(): array
    {
        $bank = Bank::query()->whereKey(1)->where('is_active', true)->first();
        $branch = BankBranch::query()->whereKey(1)->where('is_active', true)->first();
        if ($bank === null || $branch === null || (int) $branch->bank_id !== (int) $bank->id) {
            throw new InvalidEmployeeField('Bank 1 and branch 1 are required to save an account number.');
        }

        return [(int) $bank->id, (int) $branch->id];
    }

    private function changeBank(Employment $employment, string $fieldKey, string $value, string $from, string $asOf): void
    {
        $this->changeBankValues($employment, [$fieldKey => $value], $from, $asOf);
    }

    /** @param  array<string, string>  $pending */
    private function changeBankValues(Employment $employment, array $pending, string $from, string $asOf): void
    {
        $current = $this->banks->on($employment, $asOf);
        $isCash = $current?->is_cash ?? false;
        $bankId = $current?->bank_id;
        $branchId = $current?->bank_branch_id;
        $accountNo = $current?->account_no;
        $accountName = $this->bankAccountName($employment, $current?->account_name);

        if (isset($pending['is_cash'])) {
            $isCash = $this->boolValue($pending['is_cash']);
        }

        if (isset($pending['bank'])) {
            $bank = $this->uniqueByName(Bank::query()->where('is_active', true)->where('name', $pending['bank'])->get(), 'bank');
            $bankId = $bank->id;
            $isCash = false;
            if ($branchId !== null) {
                $branch = BankBranch::query()->find($branchId);
                if ($branch === null || (int) $branch->bank_id !== (int) $bankId) {
                    $branchId = null;
                }
            }
        }

        if (isset($pending['bank_branch'])) {
            $branchQuery = BankBranch::query()->where('is_active', true)->where('name', $pending['bank_branch']);
            if ($bankId !== null) {
                $branchQuery->where('bank_id', $bankId);
            }
            $branch = $this->uniqueByName($branchQuery->get(), 'branch');
            $branchId = $branch->id;
            $bankId = $branch->bank_id;
            $isCash = false;
        }

        if (isset($pending['account_no'])) {
            $accountNo = $pending['account_no'];
            $isCash = false;
            if ($bankId === null || $branchId === null) {
                [$bankId, $branchId] = $this->defaultBankAndBranch();
            }
        }

        $this->banks->set($employment, [
            'effective_from' => $from,
            'is_cash' => $isCash,
            'bank_id' => $bankId,
            'bank_branch_id' => $branchId,
            'account_no' => $accountNo,
            'account_name' => $accountName,
        ]);
    }

    private function bankAccountName(Employment $employment, mixed $currentName): string
    {
        foreach ([
            $currentName,
            $employment->person?->name_with_initials,
            $employment->person?->full_name,
            'Account',
        ] as $candidate) {
            $name = trim((string) ($candidate ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return 'Account';
    }

    private function upsertEmergency(Employment $employment, string $fieldKey, string $value): void
    {
        $existing = $employment->person->emergencyContacts->sortBy('id')->first();
        $payload = [
            'id' => $existing?->id,
            'name' => (string) ($existing?->name ?? ''),
            'relationship' => (string) ($existing?->relationship ?? ''),
            'phone' => (string) ($existing?->phone ?? ''),
            'address' => (string) ($existing?->address ?? ''),
        ];

        $map = [
            'emergency_name' => 'name',
            'emergency_relationship' => 'relationship',
            'emergency_phone' => 'phone',
            'emergency_address' => 'address',
        ];
        $payload[$map[$fieldKey]] = $value;

        if ($payload['name'] === '' || $payload['relationship'] === '' || $payload['phone'] === '') {
            throw new InvalidEmployeeField('Emergency contact name, relationship and phone are required.');
        }

        $this->persons->upsertChild($employment->person, 'emergency', $payload);
    }

    private function enrolFingerprint(Employment $employment, string $value, string $from, string $asOf): void
    {
        if (! ctype_digit($value) || (int) $value < 1) {
            throw new InvalidEmployeeField('Fingerprint ID must be a whole number.');
        }

        $open = BiometricEnrolment::query()
            ->where('employment_id', $employment->id)
            ->whereNull('valid_to')
            ->orderByDesc('valid_from')
            ->first();

        $group = $open?->device_group ?: HireWizard::DEFAULT_DEVICE_GROUP;
        if (! DeviceGroup::query()->where('code', $group)->where('is_active', true)->exists()) {
            throw new InvalidEmployeeField('Device group '.$group.' is not active.');
        }

        $this->enrolments->enrol($employment, $group, (int) $value, $from);
    }

    private function effectiveFromOnOrAfterHire(Employment $employment, ?string $effectiveFrom): ?string
    {
        if ($effectiveFrom === null || trim($effectiveFrom) === '') {
            return $effectiveFrom;
        }

        $from = CarbonImmutable::parse($effectiveFrom, config('app.timezone'))->toDateString();
        $hire = CarbonImmutable::parse($employment->hire_date, config('app.timezone'))->toDateString();

        return $from < $hire ? $hire : $from;
    }

    private function compensationFrom(Employment $employment, string $effectiveFrom): string
    {
        $tz = config('app.timezone');
        $from = CarbonImmutable::parse($effectiveFrom, $tz)->startOfMonth();
        $hire = CarbonImmutable::parse($employment->hire_date, $tz)->startOfDay();

        if ($from->lt($hire)) {
            $from = $hire->day === 1 ? $hire : $hire->startOfMonth()->addMonth();
        }

        return $from->toDateString();
    }

    private function categoryId(string $name): int
    {
        return (int) $this->uniqueByName(
            EmployeeCategory::query()->where('is_active', true)->where('name', $name)->get(),
            'employee category',
        )->id;
    }

    private function staffCategory(string $name): StaffWorkCategory
    {
        /** @var StaffWorkCategory $category */
        $category = $this->uniqueByName(
            StaffWorkCategory::query()->where('is_active', true)->where('name', $name)->get(),
            'employment regulations',
        );

        return $category;
    }

    private function shiftId(string $name): int
    {
        $matches = Shift::query()
            ->where('is_active', true)
            ->where(function ($query) use ($name) {
                $query->where('name', $name)->orWhere('code', $name);
            })
            ->get();

        return (int) $this->uniqueByName($matches, 'shift')->id;
    }

    /** @param  Collection<int, mixed>  $matches */
    private function uniqueByName($matches, string $label): mixed
    {
        if ($matches->count() !== 1) {
            throw new InvalidEmployeeField($matches->isEmpty() ? 'Unknown '.$label.' name.' : ucfirst($label).' name is not unique.');
        }

        return $matches->first();
    }

    /** @param  class-string<\BackedEnum>  $enum */
    private function enumValue(string $enum, string $value, string $label): string
    {
        $normalised = strtoupper(str_replace([' ', '-'], '_', trim($value)));
        $case = $enum::tryFrom($normalised);
        if ($case === null) {
            throw new InvalidEmployeeField($label.' is invalid.');
        }

        return $case->value;
    }

    private function arriveFrom(string $value): string
    {
        $normalised = strtoupper(trim($value));
        if ($normalised === 'HOME' || $normalised === 'BOARDING') {
            return $normalised;
        }

        foreach (ArriveWorkFrom::cases() as $case) {
            if (strcasecmp($case->label(), $value) === 0) {
                return $case->value;
            }
        }

        throw new InvalidEmployeeField('Arrive from is invalid.');
    }

    private function otMode(string $value): ?string
    {
        $normalised = strtoupper(trim($value));
        if ($normalised === '' || $normalised === 'DEFAULT') {
            return 'DEFAULT';
        }
        if (OtMode::tryFrom($normalised) === null) {
            throw new InvalidEmployeeField('OT mode is invalid.');
        }

        return $normalised;
    }

    private function lateValue(string $value): string
    {
        $normalised = strtoupper(trim($value));
        if (in_array($normalised, ['DEFAULT', 'YES', 'NO'], true)) {
            return $normalised;
        }
        if (in_array($normalised, ['Y', 'TRUE', '1'], true)) {
            return 'YES';
        }
        if (in_array($normalised, ['N', 'FALSE', '0'], true)) {
            return 'NO';
        }

        throw new InvalidEmployeeField('Late must be Default, Yes or No.');
    }

    private function boolValue(string $value): bool
    {
        $normalised = strtoupper(trim($value));
        if (in_array($normalised, ['YES', 'Y', 'TRUE', '1'], true)) {
            return true;
        }
        if (in_array($normalised, ['NO', 'N', 'FALSE', '0'], true)) {
            return false;
        }

        throw new InvalidEmployeeField('Use Yes or No.');
    }

    private function money(string $value): string
    {
        $amount = str_replace([',', ' '], '', $value);
        if (! is_numeric($amount)) {
            throw new InvalidEmployeeField('Amount must be a number.');
        }

        return number_format((float) $amount, 2, '.', '');
    }

    private function sameValue(string $current, string $incoming): bool
    {
        if (strcasecmp(trim($current), trim($incoming)) === 0) {
            return true;
        }

        $left = str_replace([',', ' '], '', $current);
        $right = str_replace([',', ' '], '', $incoming);
        if (is_numeric($left) && is_numeric($right)) {
            return bccomp(number_format((float) $left, 2, '.', ''), number_format((float) $right, 2, '.', ''), 2) === 0;
        }

        return false;
    }
}
