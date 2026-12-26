<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Exports\HrReportExport;
use Modules\CoreHr\Livewire\HrReportsIndex;
use Modules\CoreHr\Services\EmploymentService;
use Modules\CoreHr\Services\PersonService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Enums\LeavePortion;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Services\LeaveService;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Services\CompensationService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class HrReportsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_screen_needs_employee_view(): void
    {
        $this->actingAs(User::factory()->allCompanies()->create(['must_change_password' => false]))
            ->get(route('reports.employees'))
            ->assertForbidden();
    }

    public function test_screen_is_limited_to_the_selected_company(): void
    {
        $a = $this->company();
        $b = $this->company();
        $inA = $this->hired('2026-01-01', $a);
        $inB = $this->hired('2026-01-01', $b);
        $this->loginAs('hr-officer', $a);
        CompanyContext::set($a->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'active')
            ->call('runReport')
            ->assertSee($inA->employee_no)
            ->assertDontSee($inB->employee_no);
    }

    public function test_detail_and_summary_reports_are_hidden(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->assertDontSee('Employee Detail Report')
            ->assertDontSee('Employee Summary Sheet')
            ->assertDontSee('Inactive Employees')
            ->assertSee('Active Employees')
            ->assertSet('reportType', 'active');
    }

    public function test_active_report_column_picker_includes_requested_employee_columns(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $html = Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'active')
            ->html();

        foreach ([
            'Date of join',
            'Date of appointment',
            'Driving licence no.',
            'Email',
            'Distance (km)',
            'Department',
            'Section',
            'Subsection',
            'Fingerprint ID',
            'Employment Regulations',
            'Shift',
            'OT mode',
            'Late',
            'Early',
        ] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_active_list_excludes_inactive_employees(): void
    {
        $c = $this->company();
        $active = $this->hired('2026-01-01', $c);
        $inactive = app(EmploymentService::class)->suspend($this->hired('2026-01-01', $c), '2026-06-01', 'Hold');
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'active')
            ->call('runReport')
            ->assertSee($active->employee_no)
            ->assertDontSee($inactive->employee_no)
            ->assertDontSee('Inactive Employees');
    }

    public function test_resigned_and_recruitment_respect_date_range(): void
    {
        $c = $this->company();
        $svc = app(EmploymentService::class);
        $resigned = $svc->exit($this->hired('2026-01-01', $c), '2026-06-15', ExitReason::RESIGNATION);
        $svc->exit($this->hired('2026-01-01', $c), '2026-08-01', ExitReason::RESIGNATION);
        $newHire = $this->hired('2026-05-10', $c);

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'resigned')
            ->set('dateFrom', '2026-06-01')
            ->set('dateTo', '2026-06-30')
            ->call('runReport')
            ->assertSee($resigned->employee_no)
            ->set('reportType', 'recruitment')
            ->set('dateFrom', '2026-05-01')
            ->set('dateTo', '2026-05-31')
            ->call('runReport')
            ->assertSee($newHire->employee_no);
    }

    public function test_summary_history_birthday_probation_electorate(): void
    {
        $c = $this->company();
        $person = app(PersonService::class)->create([
            'nic' => null,
            'passport_no' => 'NHRREP001',
            'first_name' => 'July',
            'last_name' => 'Born',
            'name_with_initials' => 'J. Born',
            'date_of_birth' => '1990-07-15',
            'gender' => 'MALE',
            'electorate' => 'Gampaha',
            'polling_division' => 'Attanagalla',
            'gn_division' => 'GN-01',
        ]);
        $e = $this->hired('2026-01-01', $c, [
            'type' => EmploymentType::PROBATION->value,
            'confirmation_due_date' => '2026-07-01',
        ], $person);

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'summary')
            ->set('employmentId', $e->id)
            ->call('runReport')
            ->assertSee($e->employee_no)
            ->assertSee('Gampaha')
            ->set('reportType', 'history')
            ->set('employmentId', $e->id)
            ->call('runReport')
            ->assertSee('HIRE')
            ->set('reportType', 'birthdays')
            ->set('month', '2026-07')
            ->call('runReport')
            ->assertSee($e->employee_no)
            ->set('reportType', 'probation')
            ->set('month', '2026-07')
            ->call('runReport')
            ->assertSee($e->employee_no)
            ->set('reportType', 'electorate')
            ->call('runReport')
            ->assertSee('Gampaha')
            ->assertSee('Attanagalla');
    }

    public function test_salary_increment_report_lists_compensation_rows(): void
    {
        $this->seed(PayComponentSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        app(CompensationService::class)->set($e, '2026-01-01', [
            'basic_salary' => '50000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'change_reason' => 'Opening',
        ]);
        app(CompensationService::class)->set($e, '2026-06-01', [
            'basic_salary' => '55000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'change_reason' => 'Annual increment',
        ]);

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'increments')
            ->set('dateFrom', '2026-06-01')
            ->set('dateTo', '2026-06-30')
            ->call('runReport')
            ->assertSee('55,000.00')
            ->assertSee('Annual increment');
    }

    public function test_leave_applied_report_and_excel_downloads(): void
    {
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();
        app(LeaveService::class)->request($e, $type->id, '2026-12-10', LeavePortion::FULL, $user, ['pre_approved' => true]);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'leave')
            ->set('dateFrom', '2026-12-10')
            ->set('dateTo', '2026-12-10')
            ->call('runReport')
            ->assertSee($e->employee_no);

        Excel::fake();
        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'active')
            ->set('selectedColumns', ['employee_no', 'nic', 'org_unit'])
            ->call('download');
        Excel::assertDownloaded('hr-report-active.xlsx', function (HrReportExport $export) {
            return $export->headings() === ['Employee no.', 'NIC', 'Org unit'];
        });

        Excel::fake();
        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'leave')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->call('download');
        Excel::assertDownloaded('hr-report-leave.xlsx', fn (HrReportExport $export) => true);
    }

    public function test_leave_applied_report_hides_mode_and_filters_by_leave_type(): void
    {
        $this->seed(LeaveSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $c = $this->company();
        $medical = $this->hired('2026-01-01', $c);
        $monthly = $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $ml = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $med = LeaveType::query()->where('code', 'MED')->firstOrFail();
        app(LeaveService::class)->request($monthly, $ml->id, '2026-12-10', LeavePortion::FULL, $user, ['pre_approved' => true]);
        app(LeaveService::class)->request($medical, $med->id, '2026-12-11', LeavePortion::FULL, $user, ['pre_approved' => true]);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'leave')
            ->assertDontSee('Mode')
            ->assertDontSeeHtml('wire:model.live="leaveMode"')
            ->assertSee('Leave type')
            ->assertSeeHtml('id="leaveTypeId"')
            ->assertSee('Monthly Leave')
            ->assertSee('Medical leave')
            ->set('dateFrom', '2026-12-01')
            ->set('dateTo', '2026-12-31')
            ->set('leaveTypeId', $med->id)
            ->call('runReport')
            ->assertSee($medical->employee_no)
            ->assertDontSee($monthly->employee_no);
    }

    public function test_detail_report_shows_only_selected_columns(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'detail')
            ->set('selectedColumns', ['employee_no', 'name_with_initials', 'nic'])
            ->call('runReport')
            ->assertSet('error', null)
            ->assertSet('headings', ['Employee no.', 'Name with initials', 'NIC'])
            ->assertSee($e->employee_no);
    }

    public function test_detail_report_requires_at_least_one_column(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'detail')
            ->set('selectedColumns', [])
            ->call('runReport')
            ->assertSet('error', 'Select at least one column.')
            ->assertSet('reportTitle', '');
    }

    public function test_detail_report_hides_payroll_columns_without_permission(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $this->loginAs('hr-officer', $c);
        CompanyContext::set($c->id);

        $html = Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'detail')
            ->html();

        $this->assertStringContainsString('Employee (HRM)', $html);
        $this->assertStringNotContainsString('Basic salary', $html);
        $this->assertStringNotContainsString('value="basic_salary"', $html);
        $this->assertStringNotContainsString('value="account_no"', $html);
    }

    public function test_detail_report_requires_month_for_attendance_columns(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'detail')
            ->set('selectedColumns', ['employee_no', 'worked_days'])
            ->set('month', '')
            ->call('runReport')
            ->assertSet('error', 'Select a month (YYYY-MM) for attendance or leave columns.');
    }

    public function test_detail_report_excel_downloads_selected_columns(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Excel::fake();
        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'detail')
            ->set('selectedColumns', ['employee_no', 'hire_date'])
            ->call('download');
        Excel::assertDownloaded('hr-report-detail.xlsx', fn (HrReportExport $export) => true);
    }

    public function test_active_and_resigned_reports_omit_removed_columns(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company();
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $html = Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'active')
            ->html();

        foreach ([
            'Work email',
            'Polling division',
            'Confirmation due',
            'Confirmed on',
            'EPF liable',
            'HRMIS active',
            'Attendance active',
            'Payroll active',
            'Account name',
            'Paid in cash',
            'Comp. effective from',
            'VIP jobs',
            'Refundable deposit',
            'Savings deposit',
            'Breakfast, lunch and dinner',
            'Lunch and breakfast',
            'Lunch only',
            'Exit date',
            'Exit reason',
        ] as $label) {
            $this->assertStringNotContainsString($label, $html);
        }

        $this->assertStringContainsString('Designation', $html);
        $this->assertStringContainsString('Breakfast', $html);
        $this->assertStringContainsString('Lunch', $html);
        $this->assertStringContainsString('Dinner', $html);
        $this->assertStringNotContainsString('Meal fine', $html);
        $this->assertStringNotContainsString('value="meal_fine"', $html);
        $this->assertStringNotContainsString('value="pay_component_meal_fine"', $html);
        $this->assertStringContainsString('value="hostel_available"', $html);
        $this->assertStringNotContainsString('value="pay_component_hostel"', $html);
        $this->assertStringNotContainsString('>Title<', $html);
        $this->assertStringNotContainsString('>Status<', $html);
        $this->assertStringNotContainsString('>Location<', $html);
        $this->assertStringNotContainsString('>Manager<', $html);
        $this->assertStringNotContainsString('>Welfare<', $html);

        Livewire::test(HrReportsIndex::class)
            ->set('reportType', 'resigned')
            ->assertSee('Select columns')
            ->assertSee('Designation')
            ->assertSee('Exit date')
            ->assertSee('Exit reason')
            ->assertDontSee('Work email')
            ->assertDontSee('HRMIS active')
            ->assertDontSee('Breakfast, lunch and dinner')
            ->assertDontSee('Lunch and breakfast')
            ->assertDontSee('Lunch only');
    }

    public function test_reports_filter_by_calling_name_and_department(): void
    {
        $c = $this->company();
        $sales = OrgUnit::factory()->create(['company_id' => $c->id, 'name' => 'Sales']);
        $accounts = OrgUnit::factory()->create(['company_id' => $c->id, 'name' => 'Accounts']);

        $nimal = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => 'Nimal']),
            $c,
            $this->emp(),
            $this->asg($c, ['org_unit_id' => $sales->id]),
        );
        $kamal = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => 'Kamal']),
            $c,
            $this->emp(),
            $this->asg($c, ['org_unit_id' => $accounts->id]),
        );

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $screen = Livewire::test(HrReportsIndex::class)
            ->assertSee('Calling name')
            ->assertSee('Department')
            ->assertSee('Emp name')
            ->assertSeeHtml('id="departmentId"')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertSeeHtml('role="combobox"')
            ->assertDontSeeHtml('wire:model="orgUnitId"')
            ->set('reportType', 'active')
            ->set('callingName', 'Nim')
            ->call('runReport');
        $this->assertReportRowsContain($screen->get('rows'), $nimal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $kamal->employee_no);
        $screen->set('callingName', '')
            ->set('departmentId', $accounts->id)
            ->call('runReport');
        $this->assertReportRowsContain($screen->get('rows'), $kamal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $nimal->employee_no);
        $screen->set('reportType', 'electorate')
            ->set('departmentId', $sales->id)
            ->call('runReport')
            ->assertSeeHtml('overflow-auto')
            ->assertSeeHtml('max-h-[70vh]');
        $this->assertReportRowsContain($screen->get('rows'), $nimal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $kamal->employee_no);
    }

    public function test_reports_filter_by_emp_name(): void
    {
        $c = $this->company();
        $nimal = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => 'Nimal']),
            $c,
            $this->emp(['employee_no' => 'ECW 901']),
            $this->asg($c),
        );
        $kamal = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => 'Kamal']),
            $c,
            $this->emp(['employee_no' => 'ECW 902']),
            $this->asg($c),
        );

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $screen = Livewire::test(HrReportsIndex::class)
            ->assertSee('Emp name')
            ->assertDontSeeHtml('id="employeeNo"')
            ->assertSeeHtml('role="combobox"')
            ->assertSeeHtml('Search employee no or name')
            ->assertSeeHtml('<select id="departmentId"')
            ->set('reportType', 'active')
            ->set('employmentId', $nimal->id)
            ->call('runReport');
        $this->assertReportRowsContain($screen->get('rows'), $nimal->employee_no);
        $this->assertReportRowsDoNotContain($screen->get('rows'), $kamal->employee_no);
    }

    public function test_employee_report_filters_use_four_columns_per_row(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->assertSeeHtml('md:grid-cols-4')
            ->assertDontSeeHtml('md:grid-cols-3')
            ->assertDontSeeHtml('md:col-span-2');
    }

    public function test_history_report_uses_emp_name_filter_searching_no_or_name(): void
    {
        $c = $this->company();
        $employment = app(EmploymentService::class)->hire(
            $this->person(['calling_name' => 'Nimal', 'name_with_initials' => 'N. Perera']),
            $c,
            $this->emp(['employee_no' => 'ECW 911']),
            $this->asg($c),
        );

        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        Livewire::test(HrReportsIndex::class)
            ->assertSee('Emp name')
            ->assertDontSeeHtml('id="employeeNo"')
            ->set('reportType', 'history')
            ->assertSee('Emp name')
            ->assertSeeHtml('searchableSelect')
            ->assertSeeHtml('Search employee no or name')
            ->assertSee('ECW 911 — N. Perera')
            ->set('employmentId', $employment->id)
            ->call('runReport')
            ->assertSee('HIRE');
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsContain(array $rows, string $value): void
    {
        $this->assertTrue(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows to contain '.$value,
        );
    }

    /** @param  list<list<mixed>>  $rows */
    private function assertReportRowsDoNotContain(array $rows, string $value): void
    {
        $this->assertFalse(
            collect($rows)->flatten()->contains(fn ($cell) => (string) $cell === $value),
            'Expected report rows not to contain '.$value,
        );
    }
}
