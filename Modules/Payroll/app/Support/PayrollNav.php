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
     * Top bar: three dropdowns — Payroll, Loan, Advance.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $user = auth()->user();
        $items = [];

        $payrollChildren = [];
        if (self::canSeePayRuns()) {
            $payrollChildren[] = self::child('Pay runs', 'payroll.pay-runs', 'pay-runs', $active);
        }
        if ($user?->can('payroll.view')) {
            $payrollChildren[] = self::child('Pay components', 'payroll.components', 'components', $active);
            $payrollChildren[] = self::child('Statutory rates', 'payroll.statutory-rates', 'statutory-rates', $active);
            $payrollChildren[] = self::child('Tax slabs', 'payroll.tax-slabs', 'tax-slabs', $active);
            $payrollChildren[] = self::child('Attendance tiers', 'payroll.attendance-tiers', 'attendance-tiers', $active);
            $payrollChildren[] = self::child('Category pay rules', 'payroll.category-pay-rules', 'category-pay-rules', $active);
            $payrollChildren[] = self::child('Company pay settings', 'payroll.company-pay-settings', 'company-pay-settings', $active);
            $payrollChildren[] = self::child('How calculated', 'payroll.how-calculated', 'how-calculated', $active);
        }
        if ($user?->can('pay-entry.manage')) {
            $payrollChildren[] = self::child('Pay entries', 'payroll.pay-entries', 'pay-entries', $active);
        }
        if ($user?->can('compensation.view')) {
            $payrollChildren[] = self::child('Compensation', 'payroll.compensation', 'compensation', $active);
        }
        if ($user?->can('payroll.view')) {
            $payrollChildren[] = self::child('Current earnings', 'payroll.current-earnings', 'current-earnings', $active);
        }
        if ($user?->can('payroll.config')) {
            $payrollChildren[] = self::child('Year-to-date openings', 'payroll.ytd-openings', 'ytd-openings', $active);
        }
        if ($payrollChildren !== []) {
            $items[] = self::group('💰', 'Payroll', $payrollChildren);
        }

        $loanChildren = [];
        if ($user?->can('loan.manage')) {
            $loanChildren[] = self::child('Loans', 'payroll.loans', 'loans', $active);
        }
        if ($user?->can('payroll.view')) {
            $loanChildren[] = self::child('Loan types', 'payroll.loan-types', 'loan-types', $active);
        }
        if ($loanChildren !== []) {
            $items[] = self::group('🤝', 'Loan', $loanChildren);
        }

        $advanceChildren = [];
        if ($user?->can('advance.manage')) {
            $advanceChildren[] = self::child('Salary advances', 'payroll.advances', 'advances', $active);
            $advanceChildren[] = self::child('Advance groups', 'payroll.advance-groups', 'advance-groups', $active);
        }
        if ($advanceChildren !== []) {
            $items[] = self::group('💸', 'Advance', $advanceChildren);
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function group(string $icon, string $label, array $children): array
    {
        $active = false;
        foreach ($children as $child) {
            if (! empty($child['active'])) {
                $active = true;
                break;
            }
        }

        return [
            'icon' => $icon,
            'label' => $label,
            'active' => $active,
            'children' => $children,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function child(string $label, string $route, string $key, string $active): array
    {
        return [
            'label' => $label,
            'route' => route($route),
            'active' => $active === $key,
        ];
    }
}
