<?php

namespace Modules\CoreHr\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\AddressType;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Exceptions\InvalidEmployeeField;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\EmployeeFieldCatalog;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;

final class EmployeeFieldExportService
{
    public function __construct(
        private readonly EmployeeFieldCatalog $catalog,
        private readonly CompensationService $compensation,
        private readonly BankAccountService $banks,
        private readonly TimeProfileService $timeProfiles,
    ) {}

    /**
     * @param  list<string>  $fieldKeys
     * @return list<string>
     */
    public function headings(array $fieldKeys, User $user): array
    {
        $headings = ['Emp no'];
        foreach ($this->requireFields($fieldKeys, $user, false) as $field) {
            $headings[] = $field['label'];
        }

        return $headings;
    }

    /**
     * @param  list<string>  $fieldKeys
     * @return list<list<string>>
     */
    public function rows(Company $company, array $fieldKeys, User $user): array
    {
        $fields = $this->requireFields($fieldKeys, $user, false);
        $asOf = CarbonImmutable::now(config('app.timezone'))->toDateString();

        $employments = Employment::query()
            ->where('company_id', $company->id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('hrmis_active', true)
            ->with([
                'person.contacts',
                'person.addresses',
                'person.emergencyContacts',
                'employeeCategory',
                'staffWorkCategory',
            ])
            ->orderBy('employee_no')
            ->get();

        $rows = [];
        foreach ($employments as $employment) {
            $row = [(string) $employment->employee_no];
            foreach (array_keys($fields) as $fieldKey) {
                $row[] = $this->value($employment, $fieldKey, $asOf);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @param  list<string>  $fieldKeys */
    public function filename(array $fieldKeys): string
    {
        if (count($fieldKeys) !== 1) {
            return 'employee_fields.xlsx';
        }

        $safe = preg_replace('/[^a-z0-9]+/i', '_', $fieldKeys[0]) ?: 'field';

        return 'employee_field_'.$safe.'.xlsx';
    }

    public function currentValue(Employment $employment, string $fieldKey, User $user): string
    {
        $this->requireField($fieldKey, $user, false);
        $asOf = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $employment->loadMissing([
            'person.contacts',
            'person.addresses',
            'person.emergencyContacts',
            'employeeCategory',
            'staffWorkCategory',
        ]);

        return $this->value($employment, $fieldKey, $asOf);
    }

    /**
     * @return array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }
     */
    private function requireField(string $fieldKey, User $user, bool $forUpload): array
    {
        $field = $this->catalog->field($fieldKey, $user, $forUpload);
        if ($field === null) {
            throw new InvalidEmployeeField('Select a field you can export.');
        }

        return $field;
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
    private function requireFields(array $fieldKeys, User $user, bool $forUpload): array
    {
        $keys = array_values(array_unique(array_filter($fieldKeys, fn ($key) => is_string($key) && $key !== '')));
        if ($keys === []) {
            throw new InvalidEmployeeField('Select at least one field to export.');
        }

        $fields = [];
        foreach ($keys as $fieldKey) {
            $fields[$fieldKey] = $this->requireField($fieldKey, $user, $forUpload);
        }

        return $fields;
    }

    private function value(Employment $employment, string $fieldKey, string $asOf): string
    {
        $person = $employment->person;
        $assignment = $employment->assignmentOn($asOf);
        $assignment?->loadMissing(['orgUnit.parent.parent', 'designation']);
        $org = $this->orgParts($assignment?->orgUnit);

        if ($this->catalog->isPayComponent($fieldKey)) {
            return $this->componentAmount($employment, (string) $this->catalog->payComponentCode($fieldKey), $asOf);
        }

        $compensation = null;
        if (in_array($fieldKey, ['basic_salary', 'ot_rate_mode', 'ot_rate', 'attendance_tier_code'], true)) {
            $compensation = $this->compensation->on($employment, $asOf);
        }

        $bank = null;
        if (in_array($fieldKey, ['is_cash', 'bank', 'bank_branch', 'account_no'], true)) {
            $bank = $this->banks->on($employment, $asOf);
            $bank?->loadMissing(['bank', 'branch']);
        }

        $profile = null;
        if (in_array($fieldKey, ['shift', 'ot_mode', 'late_deduction'], true)) {
            $profile = $this->timeProfiles->on($employment, $asOf);
            $profile?->loadMissing('shift');
        }

        $resolved = ($profile !== null)
            ? $this->timeProfiles->resolve($employment, $profile)
            : null;

        $emergency = $person?->emergencyContacts->sortBy('id')->first();
        $address = $person?->addresses->first(
            fn ($row) => ($row->type instanceof AddressType ? $row->type : AddressType::tryFrom((string) $row->type)) === AddressType::PERMANENT
        );

        return match ($fieldKey) {
            'employee_no' => (string) $employment->employee_no,
            'hire_date' => $employment->hire_date?->toDateString() ?? '',
            'nic' => (string) ($person?->nic ?? ''),
            'passport_no' => (string) ($person?->passport_no ?? ''),
            'full_name' => (string) ($person?->full_name ?? ''),
            'name_with_initials' => (string) ($person?->name_with_initials ?? ''),
            'calling_name' => (string) ($person?->calling_name ?? ''),
            'first_name' => (string) ($person?->first_name ?? ''),
            'middle_name' => (string) ($person?->middle_name ?? ''),
            'last_name' => (string) ($person?->last_name ?? ''),
            'date_of_birth' => $person?->date_of_birth?->toDateString() ?? '',
            'gender' => $this->enumValue($person?->gender),
            'marital_status' => $this->enumValue($person?->marital_status),
            'nationality' => (string) ($person?->nationality ?? ''),
            'driving_licence_no' => (string) ($person?->driving_licence_no ?? ''),
            'region' => (string) ($person?->region ?? ''),
            'arrive_work_from' => $this->enumValue($person?->arrive_work_from),
            'mobile' => $this->contactValue($person, ContactType::MOBILE),
            'landline_no' => (string) ($person?->landline_no ?? ''),
            'office_no' => (string) ($person?->office_no ?? ''),
            'email' => $this->contactValue($person, ContactType::EMAIL),
            'address_line_1' => (string) ($address?->line1 ?? ''),
            'city' => (string) ($address?->city ?? ''),
            'province' => (string) ($person?->province ?? ''),
            'electorate_district' => (string) ($person?->electorate_district ?? ''),
            'gn_division' => (string) ($person?->gn_division ?? ''),
            'distance_km' => $person?->distance_km !== null ? (string) $person->distance_km : '',
            'type' => $this->enumValue($employment->type),
            'appointment_date' => ($employment->appointment_date ?? $employment->hire_date)?->toDateString() ?? '',
            'confirmation_due_date' => $employment->confirmation_due_date?->toDateString() ?? '',
            'epf_no' => (string) ($employment->epf_no ?? ''),
            'employee_category' => (string) ($employment->employeeCategory?->name ?? ''),
            'staff_work_category' => (string) ($employment->staffWorkCategory?->name ?? ''),
            'department' => $org['department'],
            'section' => $org['section'],
            'subsection' => $org['subsection'],
            'designation' => (string) ($assignment?->designation?->name ?? ''),
            'shift' => (string) ($profile?->shift?->name ?? ''),
            'ot_mode' => $resolved !== null ? $resolved['ot_mode']->value : '',
            'late_deduction' => $resolved !== null ? ($resolved['late_deduction'] ? 'YES' : 'NO') : '',
            'hrmis_active' => $this->yesNo($employment->hrmis_active),
            'attendance_active' => $this->yesNo($employment->attendance_active),
            'payroll_active' => $this->yesNo($employment->payroll_active),
            'hostel_available' => $this->yesNo($employment->hostel_available),
            'food_breakfast' => $this->yesNo($employment->food_breakfast),
            'food_lunch' => $this->yesNo($employment->food_lunch),
            'food_dinner' => $this->yesNo($employment->food_dinner),
            'basic_salary' => $compensation !== null ? number_format((float) $compensation->basic_salary, 2, '.', '') : '',
            'ot_rate_mode' => $this->enumValue($compensation?->ot_rate_mode),
            'ot_rate' => $compensation?->ot_rate !== null ? number_format((float) $compensation->ot_rate, 2, '.', '') : '',
            'attendance_tier_code' => (string) ($compensation?->attendance_tier_code ?? ''),
            'is_cash' => $bank !== null ? $this->yesNo($bank->is_cash) : '',
            'bank' => (string) ($bank?->bank?->name ?? ''),
            'bank_branch' => (string) ($bank?->branch?->name ?? ''),
            'account_no' => (string) ($bank?->account_no ?? ''),
            'emergency_name' => (string) ($emergency?->name ?? ''),
            'emergency_relationship' => (string) ($emergency?->relationship ?? ''),
            'emergency_phone' => (string) ($emergency?->phone ?? ''),
            'emergency_address' => (string) ($emergency?->address ?? ''),
            'fingerprint_id' => $this->fingerprintId($employment, $asOf),
            default => '',
        };
    }

    /** @return array{department: string, section: string, subsection: string} */
    private function orgParts(?OrgUnit $unit): array
    {
        $department = '';
        $section = '';
        $subsection = '';

        if ($unit === null) {
            return compact('department', 'section', 'subsection');
        }

        $type = $unit->type instanceof OrgUnitType ? $unit->type : OrgUnitType::tryFrom((string) $unit->type);
        if ($type === OrgUnitType::DEPARTMENT) {
            $department = (string) $unit->name;
        } elseif ($type === OrgUnitType::SECTION) {
            $section = (string) $unit->name;
            $department = (string) ($unit->parent?->name ?? '');
        } elseif ($type === OrgUnitType::SUBSECTION) {
            $subsection = (string) $unit->name;
            $section = (string) ($unit->parent?->name ?? '');
            $department = (string) ($unit->parent?->parent?->name ?? '');
        }

        return compact('department', 'section', 'subsection');
    }

    private function contactValue(mixed $person, ContactType $type): string
    {
        if ($person === null) {
            return '';
        }

        $contact = $person->contacts
            ->first(function ($row) use ($type) {
                $rowType = $row->type instanceof ContactType ? $row->type : ContactType::tryFrom((string) $row->type);

                return $rowType === $type && (bool) $row->is_primary;
            })
            ?? $person->contacts->first(function ($row) use ($type) {
                $rowType = $row->type instanceof ContactType ? $row->type : ContactType::tryFrom((string) $row->type);

                return $rowType === $type;
            });

        return (string) ($contact?->value ?? '');
    }

    private function componentAmount(Employment $employment, string $code, string $asOf): string
    {
        $component = PayComponent::query()->where('code', $code)->first();
        if ($component === null) {
            return '';
        }

        $row = EmployeeComponent::query()
            ->where('employment_id', $employment->id)
            ->where('pay_component_id', $component->id)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(function ($query) use ($asOf) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->first();

        return $row !== null ? number_format((float) $row->amount, 2, '.', '') : '';
    }

    private function fingerprintId(Employment $employment, string $asOf): string
    {
        $enrolment = BiometricEnrolment::query()
            ->where('employment_id', $employment->id)
            ->whereDate('valid_from', '<=', $asOf)
            ->where(function ($query) use ($asOf) {
                $query->whereNull('valid_to')
                    ->orWhereDate('valid_to', '>=', $asOf);
            })
            ->orderByDesc('valid_from')
            ->first();

        return $enrolment !== null ? (string) $enrolment->device_user_id : '';
    }

    private function enumValue(mixed $value): string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return $value === null ? '' : (string) $value;
    }

    private function yesNo(mixed $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    private function lateLabel(mixed $value): string
    {
        if ($value === null) {
            return 'DEFAULT';
        }

        return $value ? 'YES' : 'NO';
    }
}
