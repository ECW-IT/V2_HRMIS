<?php

namespace Modules\Payroll\Tests\Unit;

use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\PayRunLine;
use Modules\Payroll\Support\PayLineExplainer;
use PHPUnit\Framework\TestCase;

class PayLineExplainerTest extends TestCase
{
    private PayLineExplainer $explainer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->explainer = new PayLineExplainer;
    }

    public function test_basic_short_month(): void
    {
        $employee = $this->employee([
            'basic_salary' => '45000.00',
            'expected_days' => '24.0',
            'credited_days' => '23.00',
        ]);
        $line = $this->line([
            'code' => 'BASIC',
            'quantity' => '23.00',
            'rate' => '45000.00',
            'amount' => '43125.00',
        ]);

        $this->assertSame(
            '45000.00 × 23.00 ÷ 24.0 = 43125.00',
            $this->explainer->explain($employee, $line),
        );
    }

    public function test_basic_wages_board_absence_uses_divisor_26(): void
    {
        $employee = $this->employee([
            'basic_salary' => '45000.00',
            'expected_days' => '25.0',
            'credited_days' => '21.00',
            'nopay_days' => '4.00',
        ]);
        $line = $this->line([
            'code' => 'BASIC',
            'quantity' => '21.00',
            'rate' => '45000.00',
            'amount' => '38076.92',
        ]);

        $this->assertSame(
            '45000.00 - (45000.00 ÷ 26 × 4.00) = 38076.92',
            $this->explainer->explain($employee, $line),
        );
    }

    public function test_basic_shop_office_absence_uses_divisor_30(): void
    {
        $employee = $this->employee([
            'basic_salary' => '45000.00',
            'expected_days' => '25.0',
            'credited_days' => '23.00',
            'nopay_days' => '2.00',
        ]);
        $line = $this->line([
            'code' => 'BASIC',
            'quantity' => '23.00',
            'rate' => '45000.00',
            'amount' => '42000.00',
        ]);

        $this->assertSame(
            '45000.00 - (45000.00 ÷ 30 × 2.00) = 42000.00',
            $this->explainer->explain($employee, $line),
        );
    }

    public function test_basic_full_month(): void
    {
        $employee = $this->employee([
            'basic_salary' => '60000.00',
            'expected_days' => '25.0',
            'credited_days' => '25.00',
        ]);
        $line = $this->line([
            'code' => 'BASIC',
            'quantity' => '25.00',
            'rate' => '60000.00',
            'amount' => '60000.00',
        ]);

        $this->assertSame(
            'Full basic 60000.00 (credited days 25.00 at or above expected 25.0)',
            $this->explainer->explain($employee, $line),
        );
    }

    public function test_ot(): void
    {
        $line = $this->line([
            'code' => 'OT',
            'quantity' => '10.00',
            'rate' => '375.00',
            'amount' => '3750.00',
        ]);

        $this->assertSame(
            '375.00 × 10.00 hours = 3750.00',
            $this->explainer->explain($this->employee(), $line),
        );
    }

    public function test_late(): void
    {
        $employee = $this->employee([
            'basic_salary' => '60000.00',
            'late_minutes_chargeable' => 30,
        ]);
        $line = $this->line([
            'code' => 'LATE',
            'kind' => ComponentKind::DEDUCTION,
            'quantity' => null,
            'rate' => null,
            'amount' => '125.00',
        ]);

        $this->assertSame(
            '30 chargeable late minutes on basic 60000.00 = 125.00',
            $this->explainer->explain($employee, $line),
        );
    }

    public function test_override(): void
    {
        $line = $this->line([
            'code' => 'BASIC',
            'quantity' => '25.00',
            'rate' => '60000.00',
            'amount' => '55000.00',
            'is_override' => true,
        ]);

        $this->assertSame(
            'Manual override = 55000.00',
            $this->explainer->explain($this->employee(), $line),
        );
    }

    /** @param  array<string, mixed>  $attrs */
    private function employee(array $attrs = []): PayRunEmployee
    {
        $employee = new PayRunEmployee;
        $employee->forceFill(array_merge([
            'basic_salary' => '60000.00',
            'expected_days' => '25.0',
            'credited_days' => '25.00',
            'extra_days' => '0.00',
            'nopay_days' => '0.00',
            'late_minutes_chargeable' => 0,
            'ot_minutes' => 0,
            'ot_rate' => '375.00',
            'attendance_tier_code' => 'T1',
            'epf_base' => '60000.00',
        ], $attrs));

        return $employee;
    }

    /** @param  array<string, mixed>  $attrs */
    private function line(array $attrs = []): PayRunLine
    {
        $line = new PayRunLine;
        $line->forceFill(array_merge([
            'code' => 'BASIC',
            'kind' => ComponentKind::EARNING,
            'sheet' => 1,
            'quantity' => null,
            'rate' => null,
            'amount' => '0.00',
            'is_override' => false,
            'display_order' => 10,
        ], $attrs));

        return $line;
    }
}
