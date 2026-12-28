<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Payroll\Enums\FundCode;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\ReportNotAvailable;
use Modules\Payroll\Models\Loan;
use Modules\Payroll\Reports\PayslipData;
use Modules\Payroll\Services\FundService;
use Modules\Payroll\Services\LoanService;
use Modules\Payroll\Tests\Support\ReportFixtures;
use Tests\TestCase;

class PayslipTest extends TestCase
{
    use RefreshDatabase;
    use ReportFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReportContext();
        $this->buildLockedRun();
        $this->actingAsViewer();
    }

    public function test_payslip_data_for_the_standard_example(): void
    {
        $data = app(PayslipData::class)->for($this->row($this->employeeA));

        $earnings = collect($data['earnings'])->keyBy('code');
        $this->assertSame('57600.00', $earnings['BASIC']['amount']);
        $this->assertSame('24.00', $earnings['BASIC']['quantity']);
        $this->assertSame('60000.00 × 24.00 ÷ 25.0 = 57600.00', $earnings['BASIC']['explanation']);
        $this->assertSame('3750.00', $earnings['OT']['amount']);
        $this->assertSame('10.00', $earnings['OT']['quantity']);
        $this->assertSame('375.00', $earnings['OT']['rate']);
        $this->assertSame('375.00 × 10.00 hours = 3750.00', $earnings['OT']['explanation']);
        $this->assertSame('4000.00', $earnings['ATT_ALLOW']['amount']);
        $this->assertSame('9600.00', $earnings['PERF']['amount']);
        $this->assertSame('4800.00', $earnings['FUEL']['amount']);

        $deductions = collect($data['deductions'])->keyBy('code');
        $this->assertSame('125.00', $deductions['LATE']['amount']);
        $this->assertSame('30 chargeable late minutes on basic 60000.00 = 125.00', $deductions['LATE']['explanation']);
        $this->assertSame('4608.00', $deductions['EPF_EE']['amount']);
        $this->assertSame('10000.00', $deductions['ADVANCE']['amount']);
        $this->assertSame('5000.00', $deductions['LOAN']['amount']);
        $this->assertSame('3000.00', $deductions['MEALS']['amount']);

        $this->assertSame('79750.00', $data['gross']);
        $this->assertSame('57017.00', $data['net_pay']);
        $this->assertSame('6912.00', $data['employer_epf']);
        $this->assertSame('1728.00', $data['employer_etf']);
        $this->assertSame('******5678', $data['account_no_masked']);
        $this->assertSame('December 2026', $data['period_month_label']);
        $this->assertSame('60000.00', $data['basic_salary']);
        $this->assertSame('57600.00', $data['epf_base']);
        $this->assertSame(30, $data['late_minutes_chargeable']);
        $html = view('payroll::pdf.payslip', [
            'payslips' => [$data],
            'generatedAt' => '2026-12-05 15:18',
        ])->render();
        $this->assertStringContainsString('PAY SHEET', $html);
        $this->assertStringContainsString('ECW software', $html);
        $this->assertStringContainsString('Generated: 2026-12-05 15:18', $html);
        $this->assertStringContainsString('මූලික වැටුප', $html);
        $this->assertStringContainsString('60,000.00', $html);
        $this->assertStringContainsString('SALARY FOR EPF', $html);
        $this->assertStringContainsString('57,600.00', $html);
        $this->assertStringContainsString('Working Days', $html);
        $this->assertStringContainsString('Late Minutes', $html);
        $this->assertStringContainsString('OT Hours', $html);
        $this->assertStringContainsString('LATE MINUTES', $html);
        $this->assertStringContainsString('වැඩ කළ දින ගණන', $html);
        $this->assertStringContainsString('ප්‍රමාද මිනිත්තු ගණන', $html);
        $this->assertStringContainsString('අතිකාල පැය ගණන', $html);
        $this->assertMatchesRegularExpression(
            '/<td>Working Days<\/td>\s*<td>Late Minutes<\/td>\s*<td>OT Hours<\/td>/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/වැඩ කළ දින ගණන<\/span><\/td>\s*<td><span class="si" lang="si">ප්‍රමාද මිනිත්තු ගණන<\/span><\/td>\s*<td><span class="si" lang="si">අතිකාල පැය ගණන/',
            $html,
        );
        $this->assertMatchesRegularExpression('/<td>24<\/td>\s*<td>30<\/td>\s*<td>10\.00<\/td>/', $html);
        $this->assertStringContainsString('කාර්ය සාධන දීමනාව', $html);
        $this->assertStringContainsString('ශුද්ධ වැටුප', $html);
        $this->assertSame('මූලික වැටුප', $earnings['BASIC']['name_si']);
        $this->assertSame('කාර්ය සාධන දීමනාව', $earnings['PERF']['name_si']);
        $this->assertSame('ආහාර සඳහා අයකිරීම', $deductions['MEALS']['name_si']);
    }

    public function test_payslip_shows_super_ot_hours_separately_from_ot_hours(): void
    {
        $row = $this->row($this->employeeA);
        $ot = DB::table('pay_run_lines')
            ->where('pay_run_employee_id', $row->id)
            ->where('code', 'OT')
            ->first();

        $data = app(PayslipData::class)->for($row);
        $this->assertSame('0.00', $data['super_ot_hours']);

        $super = (array) $ot;
        unset($super['id']);
        $super['code'] = 'SUPER_OT';
        $super['quantity'] = '6.50';
        $super['rate'] = '500.00';
        $super['amount'] = '3250.00';
        $id = DB::table('pay_run_lines')->insertGetId($super);

        $data = app(PayslipData::class)->for($row->fresh());
        $this->assertSame('10.00', $data['ot_hours']);
        $this->assertSame('6.50', $data['super_ot_hours']);

        $html = view('payroll::pdf.payslip', ['payslips' => [$data]])->render();
        $this->assertMatchesRegularExpression(
            '/<td>Working Days<\/td>\s*<td>Late Minutes<\/td>\s*<td>OT Hours<\/td>\s*<td>Super OT Hours<\/td>/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/<td>24<\/td>\s*<td>30<\/td>\s*<td>10\.00<\/td>\s*<td>6\.50<\/td>/',
            $html,
        );

        $summary = DB::table('period_time_summaries')
            ->where('employment_id', $row->employment_id)
            ->where('pay_period_id', $this->run->pay_period_id)
            ->orderByDesc('version')
            ->first();
        $this->assertNotNull($summary);
        DB::table('period_time_summaries')->where('id', $summary->id)->update(['super_ot_minutes' => 390]);

        DB::table('pay_run_lines')->where('id', $id)->update([
            'quantity' => null,
            'rate' => null,
            'is_override' => true,
        ]);
        $this->assertSame('6.50', app(PayslipData::class)->for($row->fresh())['super_ot_hours']);

        DB::table('pay_run_lines')->where('id', $id)->delete();
        $this->assertSame('6.50', app(PayslipData::class)->for($row->fresh())['super_ot_hours']);
    }

    public function test_payslip_shows_the_carried_forward_amount(): void
    {
        $data = app(PayslipData::class)->for($this->row($this->employeeC));
        $this->assertSame('4600.00', $data['carried_forward_out']);
    }

    public function test_payslip_shows_loan_and_fund_balances_after_the_run(): void
    {
        $this->actingAs($this->officer);
        app(FundService::class)->adjust(
            $this->employeeA,
            FundCode::SAVINGS,
            '1500.00',
            'Opening savings for payslip test',
            $this->officer,
        );

        $this->actingAsViewer();
        $data = app(PayslipData::class)->for($this->row($this->employeeA));

        $loan = Loan::query()->where('employment_id', $this->employeeA->id)->firstOrFail();
        $this->assertSame('5000.00', app(LoanService::class)->outstanding($loan));
        $this->assertTrue(collect($data['loans'])->contains(fn ($row) => $row['outstanding'] === '5000.00'));
        $this->assertTrue(collect($data['funds'])->contains(
            fn ($row) => $row['fund'] === 'SAVINGS' && $row['balance'] === '1500.00'
        ));
    }

    public function test_payslip_is_available_when_calculated_as_draft(): void
    {
        DB::table('pay_runs')->where('id', $this->run->id)->update([
            'status' => PayRunStatus::CALCULATED->value,
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
        ]);
        $this->run->refresh();

        $data = app(PayslipData::class)->for($this->row($this->employeeA));

        $this->assertStringContainsString('DRAFT', $data['period_label']);
        $this->assertStringContainsString('not approved', $data['period_label']);
    }

    public function test_payslip_is_not_available_before_calculation(): void
    {
        DB::table('pay_runs')->where('id', $this->run->id)->update([
            'status' => PayRunStatus::DRAFT->value,
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
        ]);
        $this->run->refresh();

        $this->expectException(ReportNotAvailable::class);
        app(PayslipData::class)->for($this->row($this->employeeA));
    }

    public function test_pdf_is_produced_and_named(): void
    {
        ini_set('memory_limit', '512M');

        $row = $this->row($this->employeeA);
        $response = $this->actingAs($this->viewer)
            ->get(route('payroll.payslips.show', ['run' => $this->run, 'employee' => $row]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('payslip-'.$row->employee_no.'-2026-12.pdf', $disposition);
    }

    public function test_pdf_can_be_viewed_inline(): void
    {
        ini_set('memory_limit', '512M');

        $row = $this->row($this->employeeA);
        $response = $this->actingAs($this->viewer)
            ->get(route('payroll.payslips.show', ['run' => $this->run, 'employee' => $row, 'view' => 1]));

        $response->assertOk();
        $this->assertStringContainsString('inline', (string) $response->headers->get('content-disposition'));
    }

    public function test_selected_payslips_download_as_one_pdf(): void
    {
        ini_set('memory_limit', '512M');

        $first = $this->row($this->employeeA);
        $second = $this->row($this->employeeB);

        $response = $this->actingAs($this->viewer)
            ->get(route('payroll.payslips.batch', [
                'run' => $this->run,
                'ids' => [$first->id, $second->id],
            ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('payslips-2026-12.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_payslip_route_needs_payroll_export_and_the_company(): void
    {
        $row = $this->row($this->employeeA);

        $noExport = User::factory()
            ->forCompanies([$this->company])
            ->withRole('auditor')
            ->create(['must_change_password' => false]);
        $this->actingAs($noExport)
            ->get(route('payroll.payslips.show', ['run' => $this->run, 'employee' => $row]))
            ->assertForbidden();

        $otherCompany = $this->company();
        $outsider = User::factory()
            ->forCompanies([$otherCompany])
            ->withRole('payroll-officer')
            ->create(['must_change_password' => false]);
        $this->actingAs($outsider)
            ->get(route('payroll.payslips.show', ['run' => $this->run->id, 'employee' => $row->id]))
            ->assertNotFound();
    }
}
