<?php

namespace Modules\CoreHr\Support;

/** One row in the employee-edit confirm popup (old → new). */
final class EditChangePreview
{
    /**
     * @param  array{field: string, label: string, old: string, new: string}  $row
     * @return array{field: string, label: string, old: string, new: string}
     */
    public static function row(string $field, string $label, mixed $old, mixed $new): array
    {
        return [
            'field' => $field,
            'label' => $label,
            'old' => self::display($old),
            'new' => self::display($new),
        ];
    }

    public static function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_array($value)) {
            return collect($value)
                ->map(fn ($item) => is_scalar($item) || $item === null ? self::display($item) : json_encode($item))
                ->implode(', ');
        }

        return trim((string) $value);
    }

    public static function choiceLabel(mixed $value): string
    {
        $text = strtoupper(trim((string) ($value ?? '')));

        return match ($text) {
            '', '—' => '—',
            'DEFAULT' => 'Default',
            'YES' => 'Yes',
            'NO' => 'No',
            default => trim((string) $value),
        };
    }

    public static function relatedLabel(string $kind): string
    {
        return match ($kind) {
            'emergency' => 'Emergency contact',
            'dependent' => 'Dependent',
            'qualification' => 'Qualification',
            'experience' => 'Experience',
            default => ucwords(str_replace('_', ' ', $kind)),
        };
    }

    public static function labelFor(string $field): string
    {
        return match ($field) {
            'nic' => 'NIC',
            'date_of_birth' => 'Date of birth',
            'name_with_initials' => 'Name with initials',
            'calling_name' => 'Calling name',
            'marital_status' => 'Marital status',
            'driving_licence_no' => 'Driving licence no.',
            'landline_no' => 'Landline no.',
            'office_no' => 'Office no.',
            'arrive_work_from' => 'Arrive work from',
            'electorate_district' => 'Electorate district',
            'gn_division' => 'GN division',
            'distance_km' => 'Distance (km)',
            'full_name' => 'Full name',
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'epf_liable' => 'EPF liable',
            'epf_no' => 'EPF no.',
            'confirmation_due_date' => 'Confirmation due',
            'appointment_date' => 'Date of appointment',
            'employee_category_id' => 'Employee category',
            'staff_work_category_id' => 'Employment Regulations',
            'designation_id' => 'Designation',
            'department_id' => 'Department',
            'section_id' => 'Section',
            'subsection_id' => 'Subsection',
            'location_id' => 'Location',
            'hrmis_active' => 'HRMIS active',
            'attendance_active' => 'Attendance active',
            'payroll_active' => 'Payroll active',
            'basic_salary' => 'Basic salary',
            'ot_rate_mode' => 'OT rate mode',
            'ot_rate' => 'Fixed OT rate',
            'super_ot_rate' => 'Super OT Rate',
            'attendance_tier_code' => 'Attendance tier',
            'pay_group_id' => 'Pay group',
            'shift_id' => 'Shift',
            'ot_mode' => 'OT mode',
            'late_deduction' => 'Late',
            'evening_late' => 'Early',
            'device_user_id' => 'Finger ID',
            'hostel_available' => 'Hostel',
            'food_breakfast' => 'Breakfast',
            'food_lunch' => 'Lunch',
            'food_dinner' => 'Dinner',
            'bank_id' => 'Bank',
            'bank_branch_id' => 'Branch',
            'account_no' => 'Account no.',
            'mobile' => 'Mobile',
            'addresses' => 'Permanent address',
            default => ucwords(str_replace('_', ' ', $field)),
        };
    }
}
