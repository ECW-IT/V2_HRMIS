<?php

namespace Modules\CoreHr\Tests\Feature;

use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Services\PayPeriodService;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Services\EmployeeDetailReportService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\CoreHr\Services\HrReportService;
use Modules\CoreHr\Services\PersonService;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Models\LeaveType;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use RuntimeException;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeDetailReportServiceTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_preserves_selected_column_order(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'all'],
            ['nic', 'employee_no', 'hire_date'],
            $user,
        );

        $this->assertSame(['NIC', 'Employee no.', 'Date of join'], $result['headings']);
        $this->assertSame($e->nic ?? $e->person->nic, $result['rows'][0][0]);
        $this->assertSame($e->employee_no, $result['rows'][0][1]);
    }

    public function test_period_required_when_attendance_or_leave_selected(): void
    {
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $user = $this->loginAs('hr-manager', $c);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Select a month (YYYY-MM) for attendance or leave columns.');

        app(EmployeeDetailReportService::class)->run(
            $c,
            ['month' => ''],
            ['employee_no', 'worked_days'],
            $user,
        );
    }

    public function test_includes_payroll_and_attendance_when_period_exists(): void
    {
        $this->seed(PayComponentSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        app(CompensationService::class)->set($e, '2026-01-01', [
            'basic_salary' => '42000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'change_reason' => 'Opening',
        ]);
        $period = app(PayPeriodService::class)->ensure($c, 2026, 6);
        $this->summary($e, $period, ['worked_days' => 22]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['month' => '2026-06', 'status' => 'ACTIVE'],
            ['employee_no', 'basic_salary', 'worked_days'],
            $user,
        );

        $this->assertSame(['Employee no.', 'Basic salary', 'Worked days'], $result['headings']);
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('42,000.00', $result['rows'][0][1]);
        $this->assertSame('22.00', $result['rows'][0][2]);
    }

    public function test_includes_attendance_allowance_amount_from_tier(): void
    {
        $this->seed(PayComponentSeeder::class);
        $this->seed(PayRuleSeeder::class);
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);
        app(CompensationService::class)->set($e, '2026-01-01', [
            'basic_salary' => '42000.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'attendance_tier_code' => 'T1',
            'change_reason' => 'Opening',
        ]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $this->assertArrayHasKey('attendance_allowance_amount', $catalog['payroll']);
        $this->assertSame('Attendance allowance amount', $catalog['payroll']['attendance_allowance_amount']);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'ACTIVE'],
            ['employee_no', 'attendance_tier_code', 'attendance_allowance_amount'],
            $user,
        );

        $this->assertSame(
            ['Employee no.', 'Attendance tier', 'Attendance allowance amount'],
            $result['headings'],
        );
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('T1', $result['rows'][0][1]);
        $this->assertSame('5,000.00', $result['rows'][0][2]);
    }

    public function test_leave_columns_are_permission_and_catalog_gated(): void
    {
        $this->seed(LeaveSeeder::class);
        $c = $this->company();
        $this->hired('2026-01-01', $c);
        $officer = $this->loginAs('hr-officer', $c);
        $manager = $this->loginAs('hr-manager', $c);

        $officerCatalog = app(EmployeeDetailReportService::class)->columnCatalog($officer);
        $managerCatalog = app(EmployeeDetailReportService::class)->columnCatalog($manager);

        $this->assertArrayNotHasKey('basic_salary', $officerCatalog['payroll']);
        $this->assertSame([], $officerCatalog['payroll']);
        $this->assertArrayHasKey('basic_salary', $managerCatalog['payroll']);

        $ml = LeaveType::query()->where('code', 'ML')->firstOrFail();
        $this->assertArrayHasKey('leave_balance_'.strtolower($ml->code), $managerCatalog['leave']);
    }

    public function test_includes_separate_earning_and_deduction_component_columns(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c);

        PayComponent::factory()->create([
            'code' => 'PERF',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
            'display_order' => 100,
        ]);
        PayComponent::factory()->create([
            'code' => 'TRAVEL',
            'name' => 'Travel allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
            'display_order' => 110,
        ]);
        PayComponent::factory()->create([
            'code' => 'CANTEEN',
            'name' => 'Canteen',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 200,
        ]);
        PayComponent::factory()->create([
            'code' => 'HOSTEL',
            'name' => 'Hostel',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 210,
        ]);
        PayComponent::factory()->create([
            'code' => 'MEAL_FINE',
            'name' => 'Meal fine',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::QUANTITY_RATE,
            'display_order' => 220,
        ]);

        $compensation = app(CompensationService::class);
        $compensation->addComponent($e, 'PERF', '2500.00', '2026-01-01');
        $compensation->addComponent($e, 'TRAVEL', '1500.00', '2026-01-01');
        $compensation->addComponent($e, 'CANTEEN', '150.00', '2026-01-01');

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $this->assertArrayHasKey('pay_component_perf', $catalog['payroll']);
        $this->assertArrayHasKey('pay_component_travel', $catalog['payroll']);
        $this->assertArrayHasKey('pay_component_canteen', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_hostel', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_meal_fine', $catalog['payroll']);
        $this->assertArrayHasKey('hostel_available', $catalog['hrm']);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'ACTIVE'],
            ['employee_no', 'pay_component_perf', 'pay_component_travel', 'pay_component_canteen'],
            $user,
        );

        $this->assertSame(
            ['Employee no.', 'Performance allowance', 'Travel allowance', 'Canteen'],
            $result['headings'],
        );
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('2,500.00', $result['rows'][0][1]);
        $this->assertSame('1,500.00', $result['rows'][0][2]);
        $this->assertSame('150.00', $result['rows'][0][3]);
    }

    public function test_catalog_omits_removed_employee_report_columns(): void
    {
        $c = $this->company();
        $user = $this->loginAs('hr-manager', $c);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $hrm = $catalog['hrm'];
        $payroll = $catalog['payroll'];

        $this->assertArrayHasKey('designation', $hrm);
        $this->assertSame('Designation', $hrm['designation']);
        $this->assertArrayNotHasKey('title', $hrm);

        foreach ([
            'work_email',
            'polling_division',
            'status',
            'confirmation_due_date',
            'confirmed_on',
            'epf_liable',
            'location',
            'manager',
            'hrmis_active',
            'attendance_active',
            'payroll_active',
            'account_name',
            'is_cash',
        ] as $key) {
            $this->assertArrayNotHasKey($key, $hrm);
        }

        $this->assertArrayNotHasKey('comp_effective_from', $payroll);
        $this->assertArrayHasKey('account_no', $hrm);
        $this->assertArrayHasKey('basic_salary', $payroll);
    }

    public function test_catalog_omits_vip_savings_deposit_and_welfare_components(): void
    {
        $c = $this->company();

        PayComponent::factory()->create([
            'code' => 'VIP_JOBS',
            'name' => 'VIP jobs',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::QUANTITY_RATE,
            'display_order' => 200,
        ]);
        PayComponent::factory()->create([
            'code' => 'SAVINGS',
            'name' => 'Savings deposit',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 620,
        ]);
        PayComponent::factory()->create([
            'code' => 'DEPOSIT',
            'name' => 'Refundable deposit',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 630,
        ]);
        PayComponent::factory()->create([
            'code' => 'WELFARE',
            'name' => 'Welfare',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 640,
        ]);
        PayComponent::factory()->create([
            'code' => 'PERF',
            'name' => 'Performance allowance',
            'kind' => ComponentKind::EARNING,
            'method' => CalcMethod::FIXED,
            'display_order' => 100,
        ]);
        PayComponent::factory()->create([
            'code' => 'MEAL_BLD',
            'name' => 'Breakfast, lunch and dinner',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::PROPORTIONAL,
            'display_order' => 601,
        ]);
        PayComponent::factory()->create([
            'code' => 'MEAL_LB',
            'name' => 'Lunch and breakfast',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::PROPORTIONAL,
            'display_order' => 602,
        ]);
        PayComponent::factory()->create([
            'code' => 'MEAL_L',
            'name' => 'Lunch only',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::PROPORTIONAL,
            'display_order' => 603,
        ]);

        $user = $this->loginAs('hr-manager', $c);
        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);

        $this->assertArrayHasKey('pay_component_perf', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_vip_jobs', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_savings', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_deposit', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_welfare', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_meal_bld', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_meal_lb', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_meal_l', $catalog['payroll']);
    }

    public function test_active_catalog_omits_exit_columns_and_resigned_keeps_them(): void
    {
        $c = $this->company();
        $user = $this->loginAs('hr-manager', $c);

        $active = app(EmployeeDetailReportService::class)->columnCatalog($user, 'active');
        $resigned = app(EmployeeDetailReportService::class)->columnCatalog($user, 'resigned');

        $this->assertArrayNotHasKey('exit_date', $active['hrm']);
        $this->assertArrayNotHasKey('exit_reason', $active['hrm']);
        $this->assertArrayHasKey('exit_date', $resigned['hrm']);
        $this->assertArrayHasKey('exit_reason', $resigned['hrm']);
        $this->assertSame('Exit date', $resigned['hrm']['exit_date']);
        $this->assertSame('Exit reason', $resigned['hrm']['exit_reason']);
    }

    public function test_meal_flags_show_yes_or_no_instead_of_amount_columns(): void
    {
        $c = $this->company();
        $e = $this->hired('2026-01-01', $c, [
            'food_breakfast' => true,
            'food_lunch' => true,
            'food_dinner' => false,
        ]);

        PayComponent::factory()->create([
            'code' => 'BREAKFAST',
            'name' => 'Breakfast',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 611,
        ]);
        PayComponent::factory()->create([
            'code' => 'LUNCH',
            'name' => 'Lunch',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 612,
        ]);
        PayComponent::factory()->create([
            'code' => 'DINNER',
            'name' => 'Dinner',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::FIXED,
            'display_order' => 613,
        ]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);
        $this->assertSame('Breakfast', $catalog['payroll']['food_breakfast']);
        $this->assertSame('Lunch', $catalog['payroll']['food_lunch']);
        $this->assertSame('Dinner', $catalog['payroll']['food_dinner']);
        $this->assertArrayNotHasKey('pay_component_breakfast', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_lunch', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_dinner', $catalog['payroll']);

        $result = app(EmployeeDetailReportService::class)->run(
            $c,
            ['status' => 'ACTIVE'],
            ['employee_no', 'food_breakfast', 'food_lunch', 'food_dinner'],
            $user,
        );

        $this->assertSame(['Employee no.', 'Breakfast', 'Lunch', 'Dinner'], $result['headings']);
        $this->assertSame($e->employee_no, $result['rows'][0][0]);
        $this->assertSame('Yes', $result['rows'][0][1]);
        $this->assertSame('Yes', $result['rows'][0][2]);
        $this->assertSame('No', $result['rows'][0][3]);
    }

    public function test_meal_fine_column_is_omitted(): void
    {
        $c = $this->company();

        PayComponent::factory()->create([
            'code' => 'MEAL_FINE',
            'name' => 'Meal fine',
            'kind' => ComponentKind::DEDUCTION,
            'method' => CalcMethod::QUANTITY_RATE,
            'display_order' => 604,
        ]);

        $user = $this->loginAs('hr-manager', $c);
        $catalog = app(EmployeeDetailReportService::class)->columnCatalog($user);

        $this->assertArrayNotHasKey('meal_fine', $catalog['payroll']);
        $this->assertArrayNotHasKey('pay_component_meal_fine', $catalog['payroll']);
        $this->assertArrayHasKey('food_dinner', $catalog['payroll']);
    }

    public function test_active_and_inactive_catalogs_include_requested_employee_columns(): void
    {
        $c = $this->company();
        $user = $this->loginAs('hr-manager', $c);

        $expected = [
            'hire_date' => 'Date of join',
            'appointment_date' => 'Date of appointment',
            'driving_licence_no' => 'Driving licence no.',
            'email' => 'Email',
            'distance_km' => 'Distance (km)',
            'department' => 'Department',
            'section' => 'Section',
            'subsection' => 'Subsection',
            'fingerprint_id' => 'Fingerprint ID',
            'staff_work_category' => 'Employment Regulations',
            'shift' => 'Shift',
            'ot_mode' => 'OT mode',
            'late_deduction' => 'Late',
            'evening_late' => 'Early',
        ];

        foreach (['active', 'inactive'] as $type) {
            $hrm = app(EmployeeDetailReportService::class)->columnCatalog($user, $type)['hrm'];
            foreach ($expected as $key => $label) {
                $this->assertArrayHasKey($key, $hrm);
                $this->assertSame($label, $hrm[$key]);
            }
        }
    }

    public function test_active_and_inactive_reports_include_requested_employee_values(): void
    {
        $c = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'name' => 'Production',
            'type' => OrgUnitType::DEPARTMENT,
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'parent_id' => $department->id,
            'name' => 'Line A',
            'type' => OrgUnitType::SECTION,
        ]);
        $subsection = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'parent_id' => $section->id,
            'name' => 'Packing',
            'type' => OrgUnitType::SUBSECTION,
        ]);
        $regulations = StaffWorkCategory::factory()->create(['name' => 'Shop and Office']);
        $person = $this->person();
        app(PersonService::class)->update($person, [
            'driving_licence_no' => 'B1234567',
            'distance_km' => '12.50',
        ]);
        app(PersonService::class)->upsertContact($person, [
            'type' => ContactType::EMAIL,
            'value' => 'nimal@ecw.local',
            'is_primary' => true,
        ]);
        $e = app(EmploymentService::class)->hire(
            $person->fresh(),
            $c,
            $this->emp([
                'hire_date' => '2026-01-01',
                'appointment_date' => '2026-02-01',
                'staff_work_category_id' => $regulations->id,
            ]),
            $this->asg($c, ['org_unit_id' => $subsection->id]),
        );
        $shift = $this->shift(['name' => 'Day 08:00–17:00']);
        app(TimeProfileService::class)->set($e, [
            'effective_from' => '2026-01-01',
            'shift_id' => $shift->id,
            'ot_mode' => OtMode::BOTH,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        app(EnrolmentService::class)->enrol($e, 'NIT', 116, '2026-01-01');

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $columns = [
            'employee_no',
            'hire_date',
            'appointment_date',
            'driving_licence_no',
            'email',
            'distance_km',
            'department',
            'section',
            'subsection',
            'fingerprint_id',
            'staff_work_category',
            'shift',
            'ot_mode',
            'late_deduction',
            'evening_late',
        ];

        $active = app(HrReportService::class)->run('active', $c, [
            'user' => $user,
            'selected_columns' => $columns,
        ]);

        $this->assertSame([
            'Employee no.',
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
        ], $active['headings']);
        $this->assertSame($e->employee_no, $active['rows'][0][0]);
        $this->assertSame('2026-01-01', $active['rows'][0][1]);
        $this->assertSame('2026-02-01', $active['rows'][0][2]);
        $this->assertSame('B1234567', $active['rows'][0][3]);
        $this->assertSame('nimal@ecw.local', $active['rows'][0][4]);
        $this->assertSame((string) $e->person->fresh()->distance_km, $active['rows'][0][5]);
        $this->assertSame('Production', $active['rows'][0][6]);
        $this->assertSame('Line A', $active['rows'][0][7]);
        $this->assertSame('Packing', $active['rows'][0][8]);
        $this->assertSame('116', $active['rows'][0][9]);
        $this->assertSame('Shop and Office', $active['rows'][0][10]);
        $this->assertSame('Day 08:00–17:00', $active['rows'][0][11]);
        $this->assertSame('BOTH', $active['rows'][0][12]);
        $this->assertSame('Yes', $active['rows'][0][13]);
        $this->assertSame('No', $active['rows'][0][14]);

        app(EmploymentService::class)->suspend($e->fresh(), '2026-06-01', 'Hold');

        $inactive = app(HrReportService::class)->run('inactive', $c, [
            'user' => $user,
            'selected_columns' => $columns,
        ]);

        $this->assertSame($active['headings'], $inactive['headings']);
        $this->assertSame($e->employee_no, $inactive['rows'][0][0]);
        $this->assertSame('Production', $inactive['rows'][0][6]);
        $this->assertSame('116', $inactive['rows'][0][9]);
        $this->assertSame('Yes', $inactive['rows'][0][13]);
        $this->assertSame('No', $inactive['rows'][0][14]);
    }

    public function test_active_report_shows_inherited_category_ot_late_and_early(): void
    {
        $c = $this->company();
        $category = EmployeeCategory::factory()->create([
            'early_ot' => false,
            'evening_ot' => true,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $e = $this->hired('2026-01-01', $c, ['employee_category_id' => $category->id]);
        app(TimeProfileService::class)->set($e, [
            'effective_from' => '2026-01-01',
            'shift_id' => $this->shift()->id,
        ]);

        $user = $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $active = app(HrReportService::class)->run('active', $c, [
            'user' => $user,
            'selected_columns' => ['employee_no', 'ot_mode', 'late_deduction', 'evening_late'],
        ]);

        $this->assertSame(['Employee no.', 'OT mode', 'Late', 'Early'], $active['headings']);
        $this->assertSame($e->employee_no, $active['rows'][0][0]);
        $this->assertSame('EVENING', $active['rows'][0][1]);
        $this->assertSame('Yes', $active['rows'][0][2]);
        $this->assertSame('No', $active['rows'][0][3]);
        $this->assertNull($e->fresh()->timeProfiles()->sole()->ot_mode);
    }
}
