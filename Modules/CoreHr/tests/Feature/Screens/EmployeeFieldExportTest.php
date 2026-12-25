<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Exports\EmployeeFieldTemplateExport;
use Modules\CoreHr\Livewire\EmployeesIndex;
use Modules\CoreHr\Models\Bank;
use Modules\CoreHr\Models\BankBranch;
use Modules\CoreHr\Services\BankAccountService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\EmployeeCompensation;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeFieldExportTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-15');
    }

    public function test_employees_page_shows_export_data(): void
    {
        $company = $this->company();
        $this->hired(c: $company);
        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        $this->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Export data')
            ->assertSee('Upload data');
    }

    public function test_calling_name_export_includes_active_company_employees_and_current_values(): void
    {
        $company = $this->company();
        $other = $this->company();
        $active = $this->hired(c: $company);
        $active->person->update(['calling_name' => 'Sunil']);
        $second = $this->hired(c: $company);
        $second->person->update(['calling_name' => 'Nimal']);
        $foreign = $this->hired(c: $other);
        $foreign->person->update(['calling_name' => 'Other Co']);
        $exited = app(EmploymentService::class)->exit($this->hired(c: $company), '2026-06-30', ExitReason::RESIGNATION);
        $exited->person->update(['calling_name' => 'Left']);

        $user = $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Excel::fake();

        Livewire::test(EmployeesIndex::class)
            ->set('exportFieldKeys', ['calling_name'])
            ->call('downloadExportData');

        Excel::assertDownloaded('employee_field_calling_name.xlsx', function (EmployeeFieldTemplateExport $export) use ($active, $second, $foreign, $exited) {
            $this->assertSame(['Emp no', 'Calling name'], $export->headings());

            $rows = collect($export->array())->keyBy(fn (array $row) => $row[0]);

            return $rows->has($active->employee_no)
                && $rows[$active->employee_no][1] === 'Sunil'
                && $rows->has($second->employee_no)
                && $rows[$second->employee_no][1] === 'Nimal'
                && ! $rows->has($foreign->employee_no)
                && ! $rows->has($exited->employee_no);
        });

        $this->assertNotNull($user);
    }

    public function test_calling_name_upload_updates_immediately(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Old Name']);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['calling_name'])
            ->set('fieldExcelFile', $this->excelFile('Calling name', [
                [$employee->employee_no, 'Old Name', 'New Name'],
            ]))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $this->assertSame('New Name', $employee->person->fresh()->calling_name);
    }

    public function test_formula_data_cell_uses_the_calculated_value(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Old Name']);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['calling_name'])
            ->set('fieldExcelFile', $this->formulaExcelFile('Calling name', $employee->employee_no, 'Old Name', '="New Name"'))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $this->assertSame('New Name', $employee->person->fresh()->calling_name);
    }

    public function test_subsection_upload_changes_assignment_from_effective_date(): void
    {
        $company = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'name' => 'Production',
            'type' => OrgUnitType::DEPARTMENT,
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'parent_id' => $department->id,
            'name' => 'Upholstery',
            'type' => OrgUnitType::SECTION,
        ]);
        $subsection = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'parent_id' => $section->id,
            'name' => 'Upholstery - C',
            'type' => OrgUnitType::SUBSECTION,
        ]);
        $employee = $this->hired(c: $company);
        $employee->assignments()->update(['org_unit_id' => $section->id]);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['subsection'])
            ->set('fieldEffectiveFrom', '2026-09-01')
            ->set('fieldExcelFile', $this->excelFile('Subsection', [
                [$employee->employee_no, '', 'Upholstery - C'],
            ]))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $this->assertSame($subsection->id, $employee->fresh()->assignmentOn('2026-09-01')?->org_unit_id);
    }

    public function test_subsection_upload_starts_on_hire_date_when_effective_from_is_earlier(): void
    {
        $company = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'name' => 'Production',
            'type' => OrgUnitType::DEPARTMENT,
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'parent_id' => $department->id,
            'name' => 'Upholstery',
            'type' => OrgUnitType::SECTION,
        ]);
        $subsection = OrgUnit::factory()->create([
            'company_id' => $company->id,
            'parent_id' => $section->id,
            'name' => 'Upholstery - C',
            'type' => OrgUnitType::SUBSECTION,
        ]);
        $employee = $this->hired(hireDate: '2026-12-05', c: $company);
        $employee->assignments()->update(['org_unit_id' => $section->id]);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['subsection'])
            ->set('fieldEffectiveFrom', '2026-09-01')
            ->set('fieldExcelFile', $this->excelFile('Subsection', [
                [$employee->employee_no, '', 'Upholstery - C'],
            ]))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $this->assertSame($subsection->id, $employee->fresh()->assignmentOn('2026-12-05')?->org_unit_id);
        $this->assertNull($employee->fresh()->assignmentOn('2026-09-01'));
    }

    public function test_payroll_component_upload_updates_standing_amount(): void
    {
        $employee = $this->paid(components: ['TRAVEL' => '1000.00']);
        $company = $employee->company;

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['pay_component.travel'])
            ->set('fieldEffectiveFrom', '2026-12-01')
            ->set('fieldExcelFile', $this->excelFile('Travel allowance', [
                [$employee->employee_no, '1000.00', '2500.00'],
            ], 'Amount'))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $component = PayComponent::query()->where('code', 'TRAVEL')->firstOrFail();
        $amount = EmployeeComponent::query()
            ->where('employment_id', $employee->id)
            ->where('pay_component_id', $component->id)
            ->whereNull('effective_to')
            ->orderByDesc('effective_from')
            ->value('amount');

        $this->assertSame('2500.00', number_format((float) $amount, 2, '.', ''));
        $this->assertNotNull(app(CompensationService::class)->on($employee, '2026-12-15'));
    }

    public function test_attendance_tier_upload_updates_tier_without_checking_basic_salary(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $this->seed(PayRuleSeeder::class);
        EmployeeCompensation::query()->create([
            'company_id' => $company->id,
            'employment_id' => $employee->id,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'basic_salary' => '0.00',
            'ot_rate_mode' => OtRateMode::CALCULATED,
            'ot_rate' => null,
            'attendance_tier_code' => null,
            'change_reason' => null,
            'approval_request_id' => null,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['attendance_tier_code'])
            ->set('fieldEffectiveFrom', '2026-12-01')
            ->set('fieldExcelFile', $this->excelFile('Attendance tier', [
                [$employee->employee_no, '', 'T1'],
            ]))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $current = app(CompensationService::class)->on($employee, '2026-12-15');
        $this->assertNotNull($current);
        $this->assertSame('T1', $current->attendance_tier_code);
        $this->assertSame('0.00', $current->basic_salary);
    }

    public function test_account_number_upload_saves_bank_1_and_branch_1_when_missing(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['name_with_initials' => 'A. Tester']);
        app(BankAccountService::class)->set($employee, [
            'effective_from' => '2026-01-01',
            'is_cash' => true,
        ]);
        Bank::query()->forceCreate([
            'id' => 1,
            'code' => 'B001',
            'name' => 'Commercial Bank',
            'is_active' => true,
        ]);
        BankBranch::query()->forceCreate([
            'id' => 1,
            'bank_id' => 1,
            'code' => 'C01',
            'name' => 'Nittabuwa',
            'is_active' => true,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['account_no'])
            ->set('fieldEffectiveFrom', '2026-12-01')
            ->set('fieldExcelFile', $this->excelFile('Account number', [
                [$employee->employee_no, '', '0012345678'],
            ]))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $account = app(BankAccountService::class)->on($employee, '2026-12-15');
        $this->assertNotNull($account);
        $this->assertFalse((bool) $account->is_cash);
        $this->assertSame(1, (int) $account->bank_id);
        $this->assertSame(1, (int) $account->bank_branch_id);
        $this->assertSame('0012345678', $account->account_no);
        $this->assertSame('A. Tester', $account->account_name);
    }

    public function test_bank_columns_upload_without_account_name(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['name_with_initials' => 'A. Tester']);
        app(BankAccountService::class)->set($employee, [
            'effective_from' => '2026-01-01',
            'is_cash' => true,
        ]);
        $bank = Bank::query()->forceCreate([
            'code' => 'COMB',
            'name' => 'Commercial Bank',
            'is_active' => true,
        ]);
        $branch = BankBranch::query()->forceCreate([
            'bank_id' => $bank->id,
            'code' => 'N01',
            'name' => 'Nittambuwa',
            'is_active' => true,
        ]);

        $this->loginAs('hr-manager', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['is_cash', 'bank', 'bank_branch', 'account_no'])
            ->set('fieldEffectiveFrom', '2026-12-01')
            ->set('fieldExcelFile', $this->multiExcelFile(
                ['Paid in cash', 'Bank', 'Branch', 'Account number'],
                [[$employee->employee_no, 'No', 'Commercial Bank', 'Nittambuwa', '0012345678']],
            ))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $account = app(BankAccountService::class)->on($employee, '2026-12-15');
        $this->assertNotNull($account);
        $this->assertFalse((bool) $account->is_cash);
        $this->assertSame($bank->id, (int) $account->bank_id);
        $this->assertSame($branch->id, (int) $account->bank_branch_id);
        $this->assertSame('0012345678', $account->account_no);
        $this->assertSame('A. Tester', $account->account_name);
    }

    public function test_empty_data_cell_is_skipped(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Keep Me']);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['calling_name'])
            ->set('fieldExcelFile', $this->excelFile('Calling name', [
                [$employee->employee_no, 'Keep Me', ''],
            ]))
            ->call('uploadFieldData')
            ->assertSet('fieldImportErrors', []);

        $this->assertSame('Keep Me', $employee->person->fresh()->calling_name);
    }

    public function test_unknown_employee_number_is_reported(): void
    {
        $company = $this->company();
        $this->hired(c: $company);
        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['calling_name'])
            ->set('fieldExcelFile', $this->excelFile('Calling name', [
                ['NO-SUCH', '', 'Ghost'],
            ]))
            ->call('uploadFieldData')
            ->assertSet('fieldImportErrors', ['Row 2: Unknown employee number.']);
    }

    public function test_user_without_employee_update_cannot_upload_hrm_fields(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Locked']);

        $user = User::factory()->forCompanies([$company])->withPermissions('employee.view')->create([
            'must_change_password' => false,
        ]);
        $this->actingAs($user);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->call('openFieldUpload')
            ->assertForbidden();

        $this->assertSame('Locked', $employee->person->fresh()->calling_name);
    }

    public function test_user_without_compensation_view_does_not_see_payroll_fields(): void
    {
        $company = $this->company();
        $this->hired(c: $company);
        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->call('openExportData')
            ->assertSee('Calling name')
            ->assertDontSee('Basic salary')
            ->assertDontSee('Travel allowance');
    }

    public function test_multiple_fields_export_includes_each_selected_column(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Sunil', 'first_name' => 'Sunil']);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Excel::fake();

        Livewire::test(EmployeesIndex::class)
            ->set('exportFieldKeys', ['calling_name', 'first_name'])
            ->call('downloadExportData');

        Excel::assertDownloaded('employee_fields.xlsx', function (EmployeeFieldTemplateExport $export) use ($employee) {
            $this->assertSame(['Emp no', 'Calling name', 'First name'], $export->headings());

            $rows = collect($export->array())->keyBy(fn (array $row) => $row[0]);

            return $rows->has($employee->employee_no)
                && $rows[$employee->employee_no][1] === 'Sunil'
                && $rows[$employee->employee_no][2] === 'Sunil';
        });
    }

    public function test_multiple_fields_upload_updates_each_column(): void
    {
        $company = $this->company();
        $employee = $this->hired(c: $company);
        $employee->person->update(['calling_name' => 'Old Call', 'first_name' => 'Old First']);

        $this->loginAs('hr-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(EmployeesIndex::class)
            ->set('uploadFieldKeys', ['calling_name', 'first_name'])
            ->set('fieldExcelFile', $this->multiExcelFile(
                ['Calling name', 'First name'],
                [[$employee->employee_no, 'New Call', 'New First']],
            ))
            ->call('uploadFieldData')
            ->assertHasNoErrors()
            ->assertSet('fieldImportErrors', []);

        $person = $employee->person->fresh();
        $this->assertSame('New Call', $person->calling_name);
        $this->assertSame('New First', $person->first_name);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $rows
     */
    private function excelFile(string $fieldLabel, array $rows, string $valueHeading = 'Data'): UploadedFile
    {
        $export = new class($fieldLabel, $rows, $valueHeading) implements FromArray, WithHeadings
        {
            /**
             * @param  list<array{0: string, 1: string, 2: string}>  $rows
             */
            public function __construct(
                private string $fieldLabel,
                private array $rows,
                private string $valueHeading,
            ) {}

            public function headings(): array
            {
                return ['Emp no', $this->fieldLabel, $this->valueHeading];
            }

            public function array(): array
            {
                return $this->rows;
            }
        };

        $relative = 'testing/field-'.uniqid('', true).'.xlsx';
        Excel::store($export, $relative, 'local');
        $path = Storage::disk('local')->path($relative);

        return UploadedFile::fake()->createWithContent('field.xlsx', file_get_contents($path));
    }

    /**
     * @param  list<string>  $fieldLabels
     * @param  list<list<string>>  $rows
     */
    private function multiExcelFile(array $fieldLabels, array $rows): UploadedFile
    {
        $export = new class($fieldLabels, $rows) implements FromArray, WithHeadings
        {
            /**
             * @param  list<string>  $fieldLabels
             * @param  list<list<string>>  $rows
             */
            public function __construct(
                private array $fieldLabels,
                private array $rows,
            ) {}

            public function headings(): array
            {
                return array_merge(['Emp no'], $this->fieldLabels);
            }

            public function array(): array
            {
                return $this->rows;
            }
        };

        $relative = 'testing/fields-'.uniqid('', true).'.xlsx';
        Excel::store($export, $relative, 'local');
        $path = Storage::disk('local')->path($relative);

        return UploadedFile::fake()->createWithContent('fields.xlsx', file_get_contents($path));
    }

    private function formulaExcelFile(string $fieldLabel, string $employeeNo, string $current, string $formula): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Emp no', $fieldLabel, 'Data'],
            [$employeeNo, $current, null],
        ]);
        $sheet->setCellValue('C2', $formula);

        $relative = 'testing/field-formula-'.uniqid('', true).'.xlsx';
        $path = Storage::disk('local')->path($relative);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        (new Xlsx($spreadsheet))->save($path);

        return UploadedFile::fake()->createWithContent('field.xlsx', file_get_contents($path));
    }
}
