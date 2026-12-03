<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Models\PeriodTimeSummary;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Calculator\ComponentSpec;
use Modules\Payroll\Calculator\PayCalculator;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Enums\PayRunStatus;
use Modules\Payroll\Exceptions\InvalidAdvanceGroup;
use Modules\Payroll\Exports\AdvanceGroupTemplateExport;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Run\InputBuilder;
use Modules\Payroll\Services\AdvanceGroupService;
use Modules\Payroll\Services\AdvanceService;
use Modules\Payroll\Services\PayComponentService;
use Modules\Payroll\Services\PayEntryService;
use Modules\Payroll\Services\PayRuleService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class AdvanceGroupServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private AdvanceGroupService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->svc = app(AdvanceGroupService::class);
        $this->travelTo('2026-12-15');
    }

    private function user(string $role, Employment $e): User
    {
        return User::factory()
            ->forCompanies([$e->company_id])
            ->withRole($role)
            ->create(['must_change_password' => false]);
    }

    private function december(Employment $e)
    {
        return app(PayPeriodService::class)->ensure($e->company, 2026, 12);
    }

    private function november(Employment $e)
    {
        return app(PayPeriodService::class)->ensure($e->company, 2026, 11);
    }

    public function test_create_sets_auto_name_and_code(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);

        $group = $this->svc->create($p, '2026-12-10', $by, null, '50.00');

        $this->assertSame('2026-12 advance 2026-12-10', $group->name);
        $this->assertSame('202612-20261210', $group->code);
        $this->assertSame(AdvanceGroupStatus::OPEN, $group->status);
        $this->assertSame('50.00', (string) $group->percentage);
    }

    public function test_duplicate_schedule_date_is_refused(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $this->svc->create($p, '2026-12-10', $by);

        $this->expectException(InvalidAdvanceGroup::class);
        $this->svc->create($p, '2026-12-10', $by);
    }

    public function test_add_employees_creates_pending_lines_with_voucher_and_suggest(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $dec = $this->december($e);
        $nov = $this->november($e);
        $this->summary($e, $dec, ['credited_days' => 25]);

        $run = PayRun::factory()->create([
            'company_id' => $e->company_id,
            'pay_period_id' => $nov->id,
            'status' => PayRunStatus::DRAFT,
        ]);
        PayRunEmployee::factory()->create([
            'pay_run_id' => $run->id,
            'company_id' => $e->company_id,
            'employment_id' => $e->id,
            'employee_no' => $e->employee_no,
            'gross_sheet1' => '40000.00',
            'gross_sheet2' => '10000.00',
            'net_pay' => '42000.00',
        ]);
        PayRun::query()->whereKey($run->id)->update(['status' => PayRunStatus::LOCKED->value]);

        $group = $this->svc->create($dec, '2026-12-12', $by, null, '50.00');
        $lines = $this->svc->addEmployees($group, [$e->id], $by);

        $this->assertCount(1, $lines);
        $advance = $lines->first();
        $this->assertSame(AdvanceStatus::PENDING, $advance->status);
        $this->assertSame($group->id, $advance->advance_group_id);
        $this->assertSame($group->name, $advance->voucher_no);

        $fixture = $this->svc->fixtureFor($group, $e);
        $this->assertSame('50000.00', $fixture['last_month_gross']);
        $this->assertSame('42000.00', $fixture['net_salary']);
        $this->assertNotNull($fixture['now_earning']);
        $this->assertSame(
            bcmul($fixture['now_earning'], '0.50', 2),
            $fixture['suggest'],
        );
        $this->assertSame($fixture['suggest'], (string) $advance->amount);
    }

    public function test_update_approve_and_mark_paid(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $group = $this->svc->create($p, '2026-12-08', $by, null, null);
        $this->svc->addEmployees($group, [$e->id], $by);
        $advance = SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail();

        $this->svc->updateAmount($advance, '8000.00', $by);
        $this->assertSame('8000.00', (string) $advance->fresh()->amount);

        $group = $this->svc->requestApproval($group->fresh(), $by);
        $this->assertSame(AdvanceGroupStatus::REVIEW, $group->status);
        $this->assertNull($group->approval_request_id);
        $this->assertSame(AdvanceStatus::APPROVED, $advance->fresh()->status);
        $this->assertSame('8000.00', (string) $advance->fresh()->approved_amount);

        $this->svc->updateAmount($advance->fresh(), '7800.00', $by);
        $this->assertSame('7800.00', (string) $advance->fresh()->approved_amount);

        $group = $this->svc->submitForApproval($group->fresh(), $by);
        $this->assertSame(AdvanceGroupStatus::PENDING_APPROVAL, $group->status);
        $this->assertNotNull($group->approval_request_id);

        $group = $this->svc->approve($group->fresh(), $by, $group->approval_request_id);
        $this->assertSame(AdvanceGroupStatus::APPROVED, $group->status);
        $this->assertSame('7800.00', (string) $advance->fresh()->approved_amount);

        $group = $this->svc->markPaid($group, '2026-12-10', 'VOUCHER-1', $by);
        $this->assertSame(AdvanceGroupStatus::PAID, $group->status);
        $paid = $advance->fresh();
        $this->assertSame(AdvanceStatus::PAID, $paid->status);
        $this->assertSame('2026-12-10', $paid->paid_on->toDateString());
        $this->assertSame('VOUCHER-1', $paid->payment_reference);
    }

    public function test_cancel_open_group_cancels_pending_lines(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $group = $this->svc->create($p, '2026-12-05', $by);
        $this->svc->addEmployees($group, [$e->id], $by);

        $group = $this->svc->cancel($group->fresh(), $by);
        $this->assertSame(AdvanceGroupStatus::OPEN, $group->status);
        $this->assertNull($group->approval_request_id);
        $this->assertSame(
            AdvanceStatus::CANCELLED,
            SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail()->status,
        );

        // Cleared lines can be imported again on the restarted group.
        $this->svc->addEmployees($group->fresh(), [$e->id], $by);
        $this->assertSame(
            1,
            SalaryAdvance::query()
                ->where('advance_group_id', $group->id)
                ->where('status', '!=', AdvanceStatus::CANCELLED)
                ->count(),
        );
    }

    public function test_now_earning_and_suggest_use_live_attendance_when_period_open(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $group = $this->svc->create($p, '2026-12-14', $by, null, '50.00');

        $this->assertSame(0, PeriodTimeSummary::query()->count());

        $earning = $this->svc->nowEarning($group, $e);
        $this->assertNotNull($earning);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $earning);

        $fixture = $this->svc->fixtureFor($group, $e);
        $this->assertSame($earning, $fixture['now_earning']);
        $this->assertSame(bcmul($earning, '0.50', 2), $fixture['suggest']);
        $this->assertSame(0, PeriodTimeSummary::query()->count());
    }

    public function test_now_earning_uses_attendance_and_excludes_this_groups_advances(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $summary = $this->summary($e, $p, ['credited_days' => 25]);

        app(PayEntryService::class)->add($e, $p, ['component_code' => 'MEALS', 'amount' => '3000.00'], $by);

        $group = $this->svc->create($p, '2026-12-16', $by, null, null);
        $this->svc->addEmployees($group, [$e->id], $by);
        $line = SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail();
        $this->svc->updateAmount($line, '15000.00', $by);
        $this->svc->requestApproval($group->fresh(), $by);
        $this->svc->submitForApproval($group->fresh(), $by);
        $this->svc->approve($group->fresh(), $by);
        $this->svc->markPaid($group->fresh(), '2026-12-10', null, $by);

        $earning = $this->svc->nowEarning($group->fresh(), $e);
        $this->assertNotNull($earning);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $earning);
        $this->assertSame($earning, $this->svc->fixtureFor($group->fresh(), $e)['now_earning']);

        // Group's own PAID advance is due for recovery, but must not reduce now earning.
        $this->assertTrue(
            app(AdvanceService::class)
                ->dueFor($e->id, $p)
                ->contains(fn (SalaryAdvance $a) => (int) $a->id === (int) $line->id),
        );

        $builder = app(InputBuilder::class);
        $rules = app(PayRuleService::class)->rulesFor($e->company, $p->end_date->toDateString());
        $components = $this->componentSpecs();
        $withGroup = app(PayCalculator::class)->calculate(
            $builder->buildProvisional($summary, $p, $rules, $components, null),
        )->netPay;
        $this->assertTrue(bccomp($earning, number_format((float) $withGroup, 2, '.', ''), 2) > 0);

        $breakdown = $this->svc->nowEarningBreakdown($group->fresh(), $e);
        $this->assertNotNull($breakdown);
        $this->assertSame($earning, $breakdown['net']);
        $this->assertNotEmpty($breakdown['lines']);
        $this->assertArrayHasKey('name', $breakdown['lines'][0]);
        $this->assertArrayHasKey('amount', $breakdown['lines'][0]);
        $this->assertArrayHasKey('code', $breakdown['lines'][0]);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $breakdown['lines'][0]['amount']);
    }

    public function test_now_earning_deducts_other_approved_advances(): void
    {
        $e = $this->paid();
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $this->summary($e, $p, ['credited_days' => 25]);

        $group = $this->svc->create($p, '2026-12-18', $by, null, null);
        $this->svc->addEmployees($group, [$e->id], $by);

        $withoutApproved = $this->svc->nowEarning($group->fresh(), $e);
        $this->assertNotNull($withoutApproved);

        SalaryAdvance::factory()->create([
            'company_id' => $e->company_id,
            'employment_id' => $e->id,
            'pay_period_id' => $p->id,
            'amount' => '10000.00',
            'status' => AdvanceStatus::APPROVED,
            'created_by' => $by->id,
        ]);

        $withApproved = $this->svc->nowEarning($group->fresh(), $e);
        $this->assertNotNull($withApproved);
        $this->assertTrue(bccomp($withoutApproved, $withApproved, 2) > 0);
        $this->assertSame(
            0,
            bccomp(bcsub($withoutApproved, '10000.00', 2), $withApproved, 2),
        );
    }

    /** @return array<string, ComponentSpec> */
    private function componentSpecs(): array
    {
        $out = [];
        foreach (app(PayComponentService::class)->catalogue() as $c) {
            $out[$c->code] = new ComponentSpec(
                $c->code,
                $c->kind,
                $c->method,
                (int) $c->sheet,
                (bool) $c->epf_liable,
                (bool) $c->taxable,
                (int) $c->display_order,
                $c->night_base_hours !== null ? (int) $c->night_base_hours : null,
            );
        }

        return $out;
    }

    public function test_import_excel_adds_and_updates_amounts(): void
    {
        $e = $this->paid();
        $other = $this->paid('2026-01-01', $e->company);
        $by = $this->user('payroll-officer', $e);
        $p = $this->december($e);
        $group = $this->svc->create($p, '2026-12-09', $by);
        $this->svc->addEmployees($group, [$e->id], $by);

        $skipped = $this->paid('2026-01-01', $e->company);
        $path = $this->makeImportFile([
            [$e->employee_no, 'Updated', '7000.00'],
            [$other->employee_no, 'Other', '6000.00'],
            [$skipped->employee_no, 'Blank', ''],
        ]);

        $result = $this->svc->importExcel($group->fresh(), $path, $by);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['added']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame('7000.00', (string) SalaryAdvance::query()
            ->where('advance_group_id', $group->id)
            ->where('employment_id', $e->id)
            ->value('amount'));
        $this->assertTrue(SalaryAdvance::query()
            ->where('advance_group_id', $group->id)
            ->where('employment_id', $other->id)
            ->exists());
        $this->assertFalse(SalaryAdvance::query()
            ->where('advance_group_id', $group->id)
            ->where('employment_id', $skipped->id)
            ->exists());
    }

    /** @param  list<list<string>>  $rows */
    private function makeImportFile(array $rows): string
    {
        $export = new class($rows) implements FromArray, WithHeadings
        {
            /** @param  list<list<string>>  $rows */
            public function __construct(private array $rows) {}

            public function headings(): array
            {
                return AdvanceGroupTemplateExport::columnHeadings();
            }

            public function array(): array
            {
                return $this->rows;
            }
        };

        $relative = 'testing/advance-group-'.uniqid('', true).'.xlsx';
        Excel::store($export, $relative, 'local');

        return Storage::disk('local')->path($relative);
    }
}
