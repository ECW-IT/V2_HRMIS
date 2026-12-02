<?php

namespace Modules\Payroll\Support;

final class PayrollNav
{
    public static function canSeePayRuns(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->canAny([
            'payrun.manage',
            'payrun.approve',
            'payrun.lock',
            'payrun.override',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $user = auth()->user();
        $items = [];

        if (self::canSeePayRuns()) {
            $items[] = self::item('🧮', 'Pay runs', 'payroll.pay-runs', 'pay-runs', $active);
        }

        if ($user?->can('payroll.view')) {
            $items[] = self::item('💰', 'Pay components', 'payroll.components', 'components', $active);
            $items[] = self::item('📋', 'Loan types', 'payroll.loan-types', 'loan-types', $active);
            $items[] = self::item('⚖️', 'Statutory rates', 'payroll.statutory-rates', 'statutory-rates', $active);
            $items[] = self::item('📑', 'Tax slabs', 'payroll.tax-slabs', 'tax-slabs', $active);
            $items[] = self::item('📶', 'Attendance tiers', 'payroll.attendance-tiers', 'attendance-tiers', $active);
            $items[] = self::item('🎖️', 'Category pay rules', 'payroll.category-pay-rules', 'category-pay-rules', $active);
            $items[] = self::item('⚙️', 'Company pay settings', 'payroll.company-pay-settings', 'company-pay-settings', $active);
            $items[] = self::item('➗', 'How calculated', 'payroll.how-calculated', 'how-calculated', $active);
        }

        if ($user?->can('loan.manage')) {
            $items[] = self::item('🤝', 'Loans', 'payroll.loans', 'loans', $active);
        }

        if ($user?->can('advance.manage')) {
            $items[] = self::item('💸', 'Salary advances', 'payroll.advances', 'advances', $active);
            $items[] = self::item('🗂️', 'Advance groups', 'payroll.advance-groups', 'advance-groups', $active);
        }

        if ($user?->can('pay-entry.manage')) {
            $items[] = self::item('🧾', 'Pay entries', 'payroll.pay-entries', 'pay-entries', $active);
        }

        if ($user?->can('compensation.view')) {
            $items[] = self::item('💵', 'Compensation', 'payroll.compensation', 'compensation', $active);
        }

        if ($user?->can('payroll.config')) {
            $items[] = self::item('📈', 'Year-to-date openings', 'payroll.ytd-openings', 'ytd-openings', $active);
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $icon, string $label, string $route, string $key, string $active): array
    {
        return [
            'icon' => $icon,
            'label' => $label,
            'route' => route($route),
            'active' => $active === $key,
        ];
    }
}
