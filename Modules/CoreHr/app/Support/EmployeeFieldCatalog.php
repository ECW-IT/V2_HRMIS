<?php

namespace Modules\CoreHr\Support;

use App\Models\User;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Models\PayComponent;

/** Hire-form fields that can be exported (and usually uploaded) one at a time. */
final class EmployeeFieldCatalog
{
    public const PAY_COMPONENT_PREFIX = 'pay_component.';

    /**
     * @return array<string, list<array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }>>
     */
    public function grouped(?User $user, bool $forUpload = false): array
    {
        $groups = [];
        foreach ($this->fields($user, $forUpload) as $field) {
            $groups[$field['group']][] = $field;
        }

        return $groups;
    }

    /**
     * @return array<string, array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }>
     */
    public function fields(?User $user, bool $forUpload = false): array
    {
        if ($user === null || ! $user->can('employee.view')) {
            return [];
        }

        $fields = [];
        foreach ($this->definitions() as $field) {
            if (! $this->allowed($user, $field, $forUpload)) {
                continue;
            }
            $fields[$field['key']] = $this->publicField($field);
        }

        if ($this->canSeePayroll($user, $forUpload)) {
            foreach ($this->payComponentDefinitions() as $field) {
                $fields[$field['key']] = $this->publicField($field);
            }
        }

        return $fields;
    }

    /**
     * @return array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }|null
     */
    public function field(string $key, ?User $user, bool $forUpload = false): ?array
    {
        return $this->fields($user, $forUpload)[$key] ?? null;
    }

    public function isPayComponent(string $key): bool
    {
        return str_starts_with($key, self::PAY_COMPONENT_PREFIX);
    }

    public function payComponentCode(string $key): ?string
    {
        if (! $this->isPayComponent($key)) {
            return null;
        }

        $code = strtoupper(substr($key, strlen(self::PAY_COMPONENT_PREFIX)));

        return $code !== '' ? $code : null;
    }

    /**
     * @return list<array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool,
     *   export_permission: string,
     *   upload_permission: string
     * }>
     */
    private function definitions(): array
    {
        $hr = 'employee.update';
        $view = 'employee.view';

        return [
            $this->def('employee_no', 'Employee no.', 'Employment details', false, false, $view, $hr),
            $this->def('hire_date', 'Join date', 'Employment details', false, false, $view, $hr),
            $this->def('nic', 'NIC', 'Identity', true, false, $view, $hr),
            $this->def('passport_no', 'Passport no.', 'Identity', true, false, $view, $hr),
            $this->def('full_name', 'Full name', 'Personal details', true, false, $view, $hr),
            $this->def('name_with_initials', 'Name with initials', 'Personal details', true, false, $view, $hr),
            $this->def('calling_name', 'Calling name', 'Personal details', true, false, $view, $hr),
            $this->def('first_name', 'First name', 'Personal details', true, false, $view, $hr),
            $this->def('middle_name', 'Middle name', 'Personal details', true, false, $view, $hr),
            $this->def('last_name', 'Last name', 'Personal details', true, false, $view, $hr),
            $this->def('date_of_birth', 'Date of birth', 'Personal details', true, false, $view, $hr),
            $this->def('gender', 'Gender', 'Personal details', true, false, $view, $hr),
            $this->def('marital_status', 'Marital status', 'Personal details', true, false, $view, $hr),
            $this->def('nationality', 'Nationality', 'Personal details', true, false, $view, $hr),
            $this->def('driving_licence_no', 'Driving licence no.', 'Personal details', true, false, $view, $hr),
            $this->def('region', 'Region', 'Personal details', true, false, $view, $hr),
            $this->def('arrive_work_from', 'Arrive from', 'Personal details', true, false, $view, $hr),
            $this->def('mobile', 'Mobile', 'Personal details', true, false, $view, $hr),
            $this->def('landline_no', 'Landline no.', 'Personal details', true, false, $view, $hr),
            $this->def('office_no', 'Office no.', 'Personal details', true, false, $view, $hr),
            $this->def('email', 'Email', 'Personal details', true, false, $view, $hr),
            $this->def('address_line_1', 'Address', 'Personal details', true, false, $view, $hr),
            $this->def('city', 'City', 'Personal details', true, false, $view, $hr),
            $this->def('province', 'Province', 'Personal details', true, false, $view, $hr),
            $this->def('electorate_district', 'District', 'Personal details', true, false, $view, $hr),
            $this->def('gn_division', 'GN division', 'Personal details', true, false, $view, $hr),
            $this->def('distance_km', 'Distance (km)', 'Personal details', true, false, $view, $hr),
            $this->def('type', 'Employment type', 'Employment details', true, false, $view, $hr),
            $this->def('appointment_date', 'Date of appointment', 'Employment details', true, false, $view, $hr),
            $this->def('confirmation_due_date', 'Confirmation due', 'Employment details', true, false, $view, $hr),
            $this->def('epf_no', 'EPF no.', 'Employment details', true, false, $view, $hr),
            $this->def('employee_category', 'Employee category', 'Employment details', true, false, $view, $hr),
            $this->def('staff_work_category', 'Employment Regulations', 'Employment details', true, false, $view, $hr),
            $this->def('department', 'Department', 'Employment details', true, true, $view, $hr),
            $this->def('section', 'Section', 'Employment details', true, true, $view, $hr),
            $this->def('subsection', 'Subsection', 'Employment details', true, true, $view, $hr),
            $this->def('designation', 'Designation', 'Employment details', true, true, $view, $hr),
            $this->def('shift', 'Shift', 'Employment details', true, true, $view, $hr),
            $this->def('ot_mode', 'OT mode', 'Employment details', true, true, $view, $hr),
            $this->def('late_deduction', 'Late', 'Employment details', true, true, $view, $hr),
            $this->def('hrmis_active', 'HRMIS active', 'Employment details', true, false, $view, $hr),
            $this->def('attendance_active', 'Attendance active', 'Employment details', true, true, $view, $hr),
            $this->def('payroll_active', 'Payroll active', 'Employment details', true, false, $view, $hr),
            $this->def('hostel_available', 'Hostel', 'Employment details', true, false, $view, $hr),
            $this->def('food_breakfast', 'Breakfast', 'Employment details', true, false, $view, $hr),
            $this->def('food_lunch', 'Lunch', 'Employment details', true, false, $view, $hr),
            $this->def('food_dinner', 'Dinner', 'Employment details', true, false, $view, $hr),
            $this->def('basic_salary', 'Basic salary', 'Salary details', true, true, 'compensation.view', 'compensation.manage', 'Amount'),
            $this->def('ot_rate_mode', 'OT rate mode', 'Salary details', true, true, 'compensation.view', 'compensation.manage'),
            $this->def('ot_rate', 'Fixed OT rate', 'Salary details', true, true, 'compensation.view', 'compensation.manage', 'Amount'),
            $this->def('attendance_tier_code', 'Attendance tier', 'Salary details', true, true, 'compensation.view', 'compensation.manage'),
            $this->def('is_cash', 'Paid in cash', 'Bank', true, true, 'employee.bank.view', 'employee.bank.manage'),
            $this->def('bank', 'Bank', 'Bank', true, true, 'employee.bank.view', 'employee.bank.manage'),
            $this->def('bank_branch', 'Branch', 'Bank', true, true, 'employee.bank.view', 'employee.bank.manage'),
            $this->def('account_no', 'Account number', 'Bank', true, true, 'employee.bank.view', 'employee.bank.manage'),
            $this->def('emergency_name', 'Emergency contact name', 'Emergency contact', true, false, $view, $hr),
            $this->def('emergency_relationship', 'Emergency relationship', 'Emergency contact', true, false, $view, $hr),
            $this->def('emergency_phone', 'Emergency phone', 'Emergency contact', true, false, $view, $hr),
            $this->def('emergency_address', 'Emergency address', 'Emergency contact', true, false, $view, $hr),
            $this->def('fingerprint_id', 'Fingerprint ID', 'Attendance', true, true, 'attendance.device.manage', 'attendance.device.manage'),
        ];
    }

    /**
     * @return list<array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool,
     *   export_permission: string,
     *   upload_permission: string
     * }>
     */
    private function payComponentDefinitions(): array
    {
        $methods = [
            CalcMethod::FIXED->value,
            CalcMethod::PROPORTIONAL->value,
            CalcMethod::QUANTITY_RATE->value,
            CalcMethod::NIGHT_UNITS->value,
        ];
        $skip = ['ATT_ALLOW', 'MEALS', 'SALES_BONUS', 'OT_HOURS'];

        $fields = [];
        foreach (
            PayComponent::query()
                ->where('is_active', true)
                ->whereIn('kind', [ComponentKind::EARNING->value, ComponentKind::DEDUCTION->value])
                ->whereIn('method', $methods)
                ->orderBy('display_order')
                ->orderBy('code')
                ->get() as $component
        ) {
            if (in_array((string) $component->code, $skip, true)) {
                continue;
            }

            $fields[] = $this->def(
                self::PAY_COMPONENT_PREFIX.strtolower((string) $component->code),
                (string) $component->name,
                'Salary details',
                true,
                true,
                'compensation.view',
                'compensation.manage',
                'Amount',
            );
        }

        return $fields;
    }

    /**
     * @param  array{export_permission: string, upload_permission: string, uploadable: bool}  $field
     */
    private function allowed(User $user, array $field, bool $forUpload): bool
    {
        if (! $user->can($field['export_permission'])) {
            return false;
        }

        if ($forUpload && (! $field['uploadable'] || ! $user->can($field['upload_permission']))) {
            return false;
        }

        return true;
    }

    private function canSeePayroll(User $user, bool $forUpload): bool
    {
        if (! $user->can('compensation.view')) {
            return false;
        }

        return ! $forUpload || $user->can('compensation.manage');
    }

    /**
     * @param  array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool,
     *   export_permission: string,
     *   upload_permission: string
     * }  $field
     * @return array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool
     * }
     */
    private function publicField(array $field): array
    {
        return [
            'key' => $field['key'],
            'label' => $field['label'],
            'group' => $field['group'],
            'value_heading' => $field['value_heading'],
            'uploadable' => $field['uploadable'],
            'needs_effective_from' => $field['needs_effective_from'],
        ];
    }

    /**
     * @return array{
     *   key: string,
     *   label: string,
     *   group: string,
     *   value_heading: string,
     *   uploadable: bool,
     *   needs_effective_from: bool,
     *   export_permission: string,
     *   upload_permission: string
     * }
     */
    private function def(
        string $key,
        string $label,
        string $group,
        bool $uploadable,
        bool $needsEffectiveFrom,
        string $exportPermission,
        string $uploadPermission,
        string $valueHeading = 'Data',
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'value_heading' => $valueHeading,
            'uploadable' => $uploadable,
            'needs_effective_from' => $needsEffectiveFrom,
            'export_permission' => $exportPermission,
            'upload_permission' => $uploadPermission,
        ];
    }
}
