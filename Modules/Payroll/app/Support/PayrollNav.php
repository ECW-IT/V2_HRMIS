<?php

namespace Modules\Payroll\Support;

use Modules\AccessControl\Support\NavPermissionCatalog;

final class PayrollNav
{
    public static function canSeePayRuns(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->canAny([
            'payroll.view',
            'payrun.manage',
            'payrun.approve',
            'payrun.lock',
            'payrun.override',
        ]);
    }

    /**
     * Top bar: four dropdowns — Payroll, Payroll settings, Loan, Advance.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $active): array
    {
        $items = [];

        $payrollChildren = array_values(array_filter([
            NavPermissionCatalog::allows('nav.payroll.pay-runs') && self::canSeePayRuns()
                ? self::child('Pay runs', 'payroll.pay-runs', 'pay-runs', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.components')
            //     ? self::child('Pay components', 'payroll.components', 'components', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.statutory-rates')
            //     ? self::child('Statutory rates', 'payroll.statutory-rates', 'statutory-rates', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.tax-slabs')
            //     ? self::child('Tax slabs', 'payroll.tax-slabs', 'tax-slabs', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.category-pay-rules')
            //     ? self::child('Category pay rules', 'payroll.category-pay-rules', 'category-pay-rules', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.company-pay-settings')
            //     ? self::child('Company pay settings', 'payroll.company-pay-settings', 'company-pay-settings', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.pay-group-settings')
            //     ? self::child('Pay group settings', 'payroll.pay-group-settings', 'pay-group-settings', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.how-calculated')
            //     ? self::child('How calculated', 'payroll.how-calculated', 'how-calculated', $active) : null,
            NavPermissionCatalog::allows('nav.payroll.pay-entries')
                ? self::child('Payroll entries', 'payroll.pay-entries', 'pay-entries', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.compensation')
            //     ? self::child('Compensation', 'payroll.compensation', 'compensation', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.current-earnings')
            //     ? self::child('Current earnings', 'payroll.current-earnings', 'current-earnings', $active) : null,
            // NavPermissionCatalog::allows('nav.payroll.ytd-openings')
            //     ? self::child('Year-to-date openings', 'payroll.ytd-openings', 'ytd-openings', $active) : null,
        ]));
        if ($payrollChildren !== []) {
            $items[] = self::group('💰', 'Payroll', $payrollChildren);
        }

       

        $loanChildren = array_values(array_filter([
            NavPermissionCatalog::allows('nav.payroll.loans')
                ? self::child('Loans', 'payroll.loans', 'loans', $active) : null,
            NavPermissionCatalog::allows('nav.payroll.loan-types')
                ? self::child('Loan types', 'payroll.loan-types', 'loan-types', $active) : null,
        ]));
        if ($loanChildren !== []) {
            $items[] = self::group('🤝', 'Loan', $loanChildren);
        }

        $advanceChildren = array_values(array_filter([
            NavPermissionCatalog::allows('nav.payroll.advances')
                ? self::child('Salary advances', 'payroll.advances', 'advances', $active) : null,
            NavPermissionCatalog::allows('nav.payroll.advance-groups')
                ? self::child('Advance groups', 'payroll.advance-groups', 'advance-groups', $active) : null,
        ]));
        if ($advanceChildren !== []) {
            $items[] = self::group('💸', 'Advance', $advanceChildren);
        }

         $payrollSettingChildren = array_values(array_filter([
            NavPermissionCatalog::allows('nav.payroll.attendance-tiers')
                ? self::child('Attendance Allowances', 'payroll.attendance-tiers', 'attendance-tiers', $active) : null,
            NavPermissionCatalog::allows('nav.payroll.pay-rates')
                ? self::child('Fix rates', 'payroll.pay-rates', 'pay-rates', $active) : null,
        ]));
        if ($payrollSettingChildren !== []) {
            $items[] = self::group('⚙️', 'Payroll settings', $payrollSettingChildren);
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
