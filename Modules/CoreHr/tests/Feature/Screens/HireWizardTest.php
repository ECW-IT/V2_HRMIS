<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\DeviceGroup;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Database\Seeders\RegionSeeder;
use Modules\CoreHr\Database\Seeders\RelationshipSeeder;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Enums\MaritalStatus;
use Modules\CoreHr\Livewire\HireWizard;
use Modules\CoreHr\Models\District;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\GnDivision;
use Modules\CoreHr\Models\Person;
use Modules\CoreHr\Services\BankAccountService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\OrgUnit;
use Modules\Payroll\Database\Seeders\PayComponentSeeder;
use Modules\Payroll\Database\Seeders\PayRuleSeeder;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\PayRateService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class HireWizardTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    private function seedHireLookups(): void
    {
        $this->seed(RegionSeeder::class);
        $this->seed(RelationshipSeeder::class);
    }

    protected function company(array $attrs = []): Company
    {
        $company = Company::factory()->create($attrs);
        $this->seed(PayRuleSeeder::class);

        return $company;
    }

    /** @return array<string, mixed> */
    private function requiredPersonalFields(array $overrides = []): array
    {
        return array_merge([
            'fullName' => 'Nimal Perera',
            'callingName' => 'Nimal',
            'maritalStatus' => MaritalStatus::MARRIED->value,
            'nationality' => 'Sri Lankan',
            'region' => 'Buddhism',
            'arriveWorkFrom' => ArriveWorkFrom::HOME->value,
            'province' => 'Western',
            'electorateDistrict' => 'Gampaha',
            'gnDivision' => 'Nittambuwa North',
            'distanceKm' => '12.5',
            'mobile' => '0771234567',
            'addressLine1' => '12 Main St',
            'city' => 'Nittambuwa',
            'emergencyContacts' => [
                ['name' => 'Kamala Perera', 'relationship' => 'Wife', 'phone' => '0771111111', 'address' => ''],
            ],
        ], $overrides);
    }

    private function employeeCategoryId(): int
    {
        return EmployeeCategory::factory()->create()->id;
    }

    /** Walks the wizard from step 1 to step 5 for a new person. */
    private function walkToReview(string $companyId, array $employment = [], bool $withBank = true): Testable
    {
        $this->seedHireLookups();
        $this->travelTo($employment['hireDate'] ?? '2026-12-01');
        $a = $this->asg(Company::query()->findOrFail($companyId));
        $categoryId = $this->employeeCategoryId();

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $companyId)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields() as $property => $value) {
            $component->set($property, $value);
        }
        $component->call('next');

        $shift = $this->shift();

        foreach (array_merge([
            'type' => 'PERMANENT',
            'hireDate' => '2026-12-01',
            'attendanceActive' => false,
            'employeeCategoryId' => $categoryId,
            'departmentId' => $a['org_unit_id'],
            'orgUnitId' => $a['org_unit_id'],
            'designationId' => $a['designation_id'],
            'shiftId' => $shift->id,
        ], $employment) as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next');

        $salary = ($employment['type'] ?? 'PERMANENT') === 'INTERN' ? '0.00' : '55000.00';
        $component->set('basicSalary', $employment['basicSalary'] ?? $salary)
            ->set('otRateMode', $employment['otRateMode'] ?? OtRateMode::CALCULATED->value);

        if ($withBank) {
            [$bank, $branch] = $this->bankWithBranch();
            $component->set('bankId', $bank->id)->set('bankBranchId', $branch->id)->set('accountNo', '0012345678');
        } else {
            $component->set('isCash', true);
        }

        return $component->call('next');
    }

    public function test_new_person_is_hired_with_bank_and_enrolment(): void
    {
        $this->seedHireLookups();
        $this->travelTo('2026-12-01');
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 412, 'next_epf_seq' => 900]);
        $a = $this->asg($c);
        [$bank, $branch] = $this->bankWithBranch();
        $district = District::factory()->create(['code' => 'GAM', 'name' => 'Gampaha']);
        GnDivision::factory()->create(['district_id' => $district->id, 'code' => 'GN-NIT', 'name' => 'Nittambuwa North']);
        $categoryId = $this->employeeCategoryId();
        DeviceGroup::factory()->create(['code' => 'D01', 'name' => 'main']);
        $this->loginAs('hr-manager', $c);

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next')
            ->assertSet('step', 2)->assertSet('dateOfBirth', '1985-12-05')->assertSet('gender', 'MALE')
            ->assertSee('2045-12-05')
            ->assertSee('Identity');

        foreach ($this->requiredPersonalFields([
            'fullName' => 'Nimal S Perera',
            'nationality' => 'Nepalese',
            'distanceKm' => '12.5',
        ]) as $property => $value) {
            $component->set($property, $value);
        }

        $component->assertSet('nameWithInitials', 'N. S. Perera')
            ->assertSee('Nittambuwa North')
            ->assertSeeHtml('searchableSelect')
            ->assertSeeHtml('Search GN division')
            ->call('next')
            ->assertSee('ECW 412')
            ->assertDontSee('Address line 2')
            ->assertDontSee('Postal code')
            ->assertDontSee('EPF liable')
            ->assertDontSee('Reports to')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')
            ->assertSee('900')
            ->assertDontSeeHtml('wire:model="epfNo"')
            ->set('employeeCategoryId', $categoryId)
            ->assertSeeHtml('searchableSelect')
            ->assertSeeHtml('Search designation')
            ->set('departmentId', $a['org_unit_id'])->set('orgUnitId', $a['org_unit_id'])->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)->call('next')
            ->set('basicSalary', '55000.00')->set('otRateMode', OtRateMode::CALCULATED->value)
            ->set('bankId', $bank->id)->set('bankBranchId', $branch->id)->set('accountNo', '0012345678')
            ->assertSet('deviceGroup', 'D01')
            ->assertDontSeeHtml('Search device group')
            ->set('deviceUserId', 116)->call('next')
            ->assertSet('step', 5)->assertSee('Review employee')->assertSee('Western')->assertSee('Nimal S Perera')->call('hire')
            ->assertHasNoErrors()->assertRedirect();

        $e = Employment::sole();
        $this->assertSame('ECW 412', $e->employee_no);
        $this->assertTrue($e->epf_liable);
        $this->assertSame('900', $e->epf_no);
        $this->assertSame(901, $c->fresh()->next_epf_seq);
        $this->assertSame('198534000937', $e->person->nic);
        $this->assertSame('Nimal S Perera', $e->person->full_name);
        $this->assertSame('Nimal', $e->person->first_name);
        $this->assertSame('S Perera', $e->person->last_name);
        $this->assertSame('N. S. Perera', $e->person->name_with_initials);
        $this->assertSame('Nepalese', $e->person->nationality);
        $this->assertSame('N. S. Perera', app(BankAccountService::class)->on($e, '2026-12-01')->account_name);
        $comp = app(CompensationService::class)->on($e, '2026-12-01');
        $this->assertNotNull($comp);
        $this->assertSame('55000.00', $comp->basic_salary);
        $this->assertSame(OtRateMode::CALCULATED, $comp->ot_rate_mode);
        $this->assertSame('343.75', $comp->ot_rate);
        $this->assertSame($e->id, app(EnrolmentService::class)->resolve('D01', 116, '2026-12-01 08:00:00'));
        $this->assertSame('0771234567', $e->person->contacts()->where('type', 'MOBILE')->sole()->value);
        $address = $e->person->addresses()->where('type', 'PERMANENT')->sole();
        $this->assertSame('Nittambuwa', $address->city);
        $this->assertNull($address->district);
        $this->assertNull($address->line2);
        $this->assertNull($address->postal_code);
        $this->assertSame('Western', $e->person->province);
        $this->assertSame('Gampaha', $e->person->electorate_district);
        $this->assertSame('Nittambuwa North', $e->person->gn_division);
        $this->assertSame('12.5', (string) $e->person->distance_km);
        $profile = app(TimeProfileService::class)->on($e, '2026-12-01');
        $this->assertSame('PUNCH', $profile->attendance_mode->value);
        $this->assertNull($profile->ot_mode);
        $this->assertNull($profile->late_deduction);
        $this->assertNull($profile->evening_late);
    }

    public function test_hire_redirects_to_the_profile_with_a_flash_message(): void
    {
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 412]);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)->call('hire');

        $this->assertSame('ECW 412', Employment::sole()->employee_no);
        $this->assertSame('Hired as ECW 412.', session('success'));
    }

    public function test_hire_saves_multiple_emergency_contacts(): void
    {
        $this->seedHireLookups();
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 500]);
        $a = $this->asg($c);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields([
            'emergencyContacts' => [
                ['name' => 'Kamala Perera', 'relationship' => 'Wife', 'phone' => '0771111111', 'address' => 'Colombo'],
                ['name' => 'Sunil Perera', 'relationship' => 'Brother', 'phone' => '0772222222', 'address' => ''],
            ],
        ]) as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $a['org_unit_id'])->set('orgUnitId', $a['org_unit_id'])->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)->call('next')
            ->set('basicSalary', '55000.00')->set('otRateMode', OtRateMode::CALCULATED->value)
            ->set('isCash', true)->call('next')
            ->assertSee('Kamala Perera')->assertSee('Sunil Perera')
            ->call('hire')
            ->assertHasNoErrors()->assertRedirect();

        $person = Employment::sole()->person;
        $contacts = $person->emergencyContacts()->orderBy('id')->get();
        $this->assertCount(2, $contacts);
        $this->assertSame('Kamala Perera', $contacts[0]->name);
        $this->assertSame('Wife', $contacts[0]->relationship);
        $this->assertSame('0771111111', $contacts[0]->phone);
        $this->assertSame('Colombo', $contacts[0]->address);
        $this->assertSame('Sunil Perera', $contacts[1]->name);
        $this->assertSame('Brother', $contacts[1]->relationship);
        $this->assertSame('0772222222', $contacts[1]->phone);
    }

    public function test_emergency_contact_add_button_appends_rows_to_the_table(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('nic', '853400937V')
            ->call('next')
            ->assertSee('No emergency contacts added yet.')
            ->call('openAddEmergency')
            ->assertSet('showEmergencyForm', true)
            ->set('emergencyName', 'Kamala Perera')
            ->set('emergencyRelationship', 'Wife')
            ->set('emergencyPhone', '0771111111')
            ->set('emergencyAddress', 'Colombo')
            ->call('addEmergencyContact')
            ->assertHasNoErrors()
            ->assertSet('showEmergencyForm', false)
            ->assertCount('emergencyContacts', 1)
            ->assertSee('Kamala Perera')
            ->assertSee('Wife')
            ->assertSee('0771111111')
            ->assertSee('Colombo')
            ->assertSet('emergencyName', '')
            ->call('openAddEmergency')
            ->set('emergencyName', 'Sunil Perera')
            ->set('emergencyRelationship', 'Brother')
            ->set('emergencyPhone', '0772222222')
            ->call('addEmergencyContact')
            ->assertCount('emergencyContacts', 2)
            ->assertSee('Sunil Perera')
            ->call('removeEmergencyContact', 0)
            ->assertCount('emergencyContacts', 1)
            ->assertDontSee('Kamala Perera')
            ->assertSee('Sunil Perera');
    }

    public function test_review_commits_draft_emergency_contact_into_the_table(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $a = $this->asg($c);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('nic', '853400937V')
            ->call('next');

        foreach ($this->requiredPersonalFields([
            'emergencyContacts' => [],
            'showEmergencyForm' => true,
            'emergencyName' => 'Kamala Perera',
            'emergencyRelationship' => 'Wife',
            'emergencyPhone' => '0771111111',
            'emergencyAddress' => 'Colombo',
        ]) as $property => $value) {
            $component->set($property, $value);
        }

        $component
            ->set('type', 'PERMANENT')
            ->set('hireDate', '2026-12-01')
            ->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $a['org_unit_id'])
            ->set('orgUnitId', $a['org_unit_id'])
            ->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)
            ->set('basicSalary', '55000.00')
            ->set('otRateMode', OtRateMode::CALCULATED->value)
            ->set('isCash', true)
            ->call('goToReview')
            ->assertHasNoErrors()
            ->assertSet('step', 5)
            ->assertCount('emergencyContacts', 1)
            ->assertSee('Kamala Perera');
    }

    public function test_hire_saves_licence_phones_region_and_arrive_work_from(): void
    {
        $this->seedHireLookups();
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 501]);
        $a = $this->asg($c);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields([
            'drivingLicenceNo' => 'B1234567',
            'landlineNo' => '0112345678',
            'officeNo' => '0118765432',
            'arriveWorkFrom' => ArriveWorkFrom::BOARDING->value,
        ]) as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $a['org_unit_id'])->set('orgUnitId', $a['org_unit_id'])->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)->call('next')
            ->set('basicSalary', '55000.00')->set('otRateMode', OtRateMode::CALCULATED->value)
            ->set('isCash', true)->call('next')
            ->assertSee('B1234567')->assertSee('Buddhism')->assertSee('Boarding')
            ->call('hire')
            ->assertHasNoErrors()->assertRedirect();

        $person = Employment::sole()->person;
        $this->assertSame('B1234567', $person->driving_licence_no);
        $this->assertSame('0112345678', $person->landline_no);
        $this->assertSame('0118765432', $person->office_no);
        $this->assertSame('Buddhism', $person->region);
        $this->assertSame(ArriveWorkFrom::BOARDING, $person->arrive_work_from);
    }

    public function test_person_already_employed_is_stopped_at_step_one(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(HireWizard::class)->set('companyId', $e->company_id)->set('nic', $e->person->nic)->call('next')
            ->assertSet('step', 1)->assertSee('already employed')->assertSee($e->employee_no);
    }

    public function test_person_with_only_exited_employment_in_the_company_becomes_a_rejoin(): void
    {
        $c = $this->company();
        $p = $this->person();
        $old = app(EmploymentService::class)->exit($this->hired('2024-01-01', $c, p: $p), '2025-06-30', ExitReason::RESIGNATION);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)->set('companyId', $c->id)->set('nic', $p->nic)->call('next')
            ->assertSet('step', 2)->assertSet('mode', 'REJOIN')
            ->assertSet('fullName', trim(implode(' ', array_filter([$p->first_name, $p->middle_name, $p->last_name]))))
            ->assertSee($old->employee_no);
    }

    public function test_rejoin_creates_a_new_employment_for_the_existing_person(): void
    {
        $this->seedHireLookups();
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 50]);
        $p = $this->person();
        app(EmploymentService::class)->exit($this->hired('2024-01-01', $c, p: $p), '2025-06-30', ExitReason::RESIGNATION);
        $a = $this->asg($c);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);

        $component = Livewire::test(HireWizard::class)->set('companyId', $c->id)->set('nic', $p->nic)->call('next');
        foreach ($this->requiredPersonalFields([
            'fullName' => trim(implode(' ', array_filter([$p->first_name, $p->middle_name, $p->last_name]))),
            'addressLine1' => '1 Lane',
            'city' => 'Gampaha',
        ]) as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-11-20')->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $a['org_unit_id'])->set('orgUnitId', $a['org_unit_id'])->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)->call('next')
            ->set('basicSalary', '45000.00')->set('isCash', true)->call('next')
            ->call('hire')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(1, Person::query()->where('nic', $p->nic)->count());
        $new = Employment::query()->where('person_id', $p->id)->where('status', 'ACTIVE')->sole();
        $this->assertNotNull($new->previous_employment_id);
        $this->assertSame(2, Employment::query()->where('person_id', $p->id)->count());
        $this->assertSame('45000.00', app(CompensationService::class)->on($new, $new->hire_date)->basic_salary);
    }

    public function test_person_exited_from_another_company_is_hired_as_a_new_hire_of_the_same_person(): void
    {
        $a = $this->company();
        $b = $this->company();
        $p = $this->person();
        app(EmploymentService::class)->exit($this->hired('2024-01-01', $a, p: $p), '2025-06-30', ExitReason::RESIGNATION);
        $this->loginAs('hr-manager', $a, $b);
        CompanyContext::set($b->id);

        Livewire::test(HireWizard::class)->set('nic', $p->nic)->call('next')
            ->assertSet('step', 2)->assertSet('mode', 'HIRE')
            ->assertSet('fullName', trim(implode(' ', array_filter([$p->first_name, $p->middle_name, $p->last_name]))));
    }

    public function test_back_keeps_what_was_entered(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next')
            ->set('fullName', 'Nimal Perera')->call('back')
            ->assertSet('step', 1)->assertSet('nic', '853400937V')
            ->call('next')->assertSet('step', 2)->assertSet('fullName', 'Nimal Perera');
    }

    public function test_intern_hides_epf_and_is_saved_non_liable(): void
    {
        $c = $this->company(['next_epf_seq' => 50]);
        $this->loginAs('hr-manager', $c);

        $component = $this->walkToReview((string) $c->id, ['type' => 'INTERN'], false);
        $component->assertSet('epfLiable', false)->assertSet('basicSalary', '0.00')
            ->assertDontSee('EPF liable')
            ->assertDontSeeHtml('wire:model="epfNo"');
        $component->call('hire')->assertHasNoErrors()->assertRedirect();

        $e = Employment::sole();
        $this->assertFalse($e->epf_liable);
        $this->assertNull($e->epf_no);
        $this->assertSame(50, $c->fresh()->next_epf_seq);
        $this->assertSame('0.00', app(CompensationService::class)->on($e, $e->hire_date)->basic_salary);
    }

    public function test_choosing_intern_clears_the_epf_liability(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->assertSet('epfLiable', true)
            ->set('type', 'INTERN')->assertSet('epfLiable', false)->assertSet('basicSalary', '0.00')
            ->set('type', 'PERMANENT')->assertSet('epfLiable', true)->assertSet('basicSalary', '');
    }

    public function test_contract_is_not_offered_as_employment_type(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('step', 3)
            ->assertSeeHtml('<option value="PERMANENT">Permanent</option>')
            ->assertSeeHtml('<option value="PROBATION">Probation</option>')
            ->assertSeeHtml('<option value="INTERN">Intern</option>')
            ->assertDontSeeHtml('<option value="CONTRACT">')
            ->set('type', 'CONTRACT')
            ->call('next')
            ->assertHasErrors('type');
    }

    public function test_choosing_intern_shows_epf_zero_on_employment_step(): void
    {
        $c = $this->company(['next_epf_seq' => 10]);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('step', 3)
            ->set('type', 'PERMANENT')
            ->assertSee('EPF no.')
            ->assertSee('10')
            ->set('type', 'INTERN')
            ->assertSee('EPF no.')
            ->assertSee('0')
            ->assertSee('Not issued for intern.')
            ->assertSet('epfLiable', false);
    }

    public function test_designation_intern_shows_epf_zero_while_type_stays_permanent(): void
    {
        $c = $this->company(['next_epf_seq' => 10]);
        $intern = Designation::factory()->create([
            'code' => 'INT1',
            'name' => 'Intern',
            'name_key' => 'intern',
        ]);
        $other = Designation::factory()->create(['code' => 'DIR', 'name' => 'Director']);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('step', 3)
            ->set('type', 'PERMANENT')
            ->assertSee('EPF no.')
            ->assertSee('10')
            ->set('designationId', $intern->id)
            ->assertSee('EPF no.')
            ->assertSee('0')
            ->assertSee('Not issued for intern.')
            ->assertSet('epfLiable', false)
            ->set('designationId', $other->id)
            ->assertSee('EPF no.')
            ->assertSee('10')
            ->assertSee('Issued when you save.')
            ->assertSet('epfLiable', true);
    }

    public function test_probation_defaults_the_confirmation_due_date_to_six_months(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('hireDate', '2026-12-01')->set('type', 'PROBATION')
            ->assertSet('confirmationDueDate', '2027-06-01');
    }

    public function test_missing_required_fields_block_the_step(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next')
            ->assertSet('step', 2)
            ->call('next')
            ->assertSet('step', 2)
            ->assertHasErrors([
                'fullName',
                'nameWithInitials',
                'callingName',
                'maritalStatus',
                'region',
                'arriveWorkFrom',
                'province',
                'electorateDistrict',
                'gnDivision',
                'mobile',
                'emergencyContacts',
            ]);
    }

    public function test_invalid_mobile_stays_on_step_two(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields(['mobile' => '771234567']) as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->assertSet('step', 2)
            ->assertHasErrors(['mobile']);

        $component->set('mobile', '94771234567')->call('next')
            ->assertSet('step', 2)
            ->assertHasErrors(['mobile']);
    }

    public function test_missing_employee_category_blocks_step_three(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $a = $this->asg($c);
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields() as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')
            ->set('departmentId', $a['org_unit_id'])->set('orgUnitId', $a['org_unit_id'])->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)
            ->call('next')
            ->assertSet('step', 3)
            ->assertHasErrors(['employeeCategoryId']);
    }

    public function test_selecting_employee_category_autofills_ot_and_late_settings(): void
    {
        $c = $this->company();
        $category = EmployeeCategory::factory()->create([
            'early_ot' => true,
            'evening_ot' => true,
            'late_deduction' => true,
            'evening_late' => false,
        ]);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('employeeCategoryId', $category->id)
            ->assertSet('otMode', 'BOTH')
            ->assertSet('lateDeduction', 'YES')
            ->assertSet('eveningLate', 'NO')
            ->set('employeeCategoryId', '')
            ->assertSet('otMode', 'NONE')
            ->assertSet('lateDeduction', 'NO')
            ->assertSet('eveningLate', 'YES');
    }

    public function test_non_intern_hire_auto_issues_epf_and_skips_taken_numbers(): void
    {
        $c = $this->company(['next_epf_seq' => 1]);
        $this->hired('2026-01-01', $c, ['epf_no' => '1']);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->assertDontSee('EPF liable')
            ->assertDontSeeHtml('wire:model="epfNo"')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::query()->where('status', 'ACTIVE')->orderByDesc('id')->first();
        $this->assertNotNull($e);
        $this->assertTrue($e->epf_liable);
        $this->assertSame('2', $e->epf_no);
        $this->assertSame(3, $c->fresh()->next_epf_seq);
    }

    public function test_wizard_needs_employee_create(): void
    {
        $c = $this->company();
        $this->loginAs('hr-officer', $c);
        $this->get(route('employees.create'))->assertOk();

        $this->loginAs('auditor', $c);
        $this->get(route('employees.create'))->assertForbidden();
    }

    public function test_step_one_uses_session_company_and_hides_company_picker(): void
    {
        $mine = $this->company(['name' => 'Alpha Garments']);
        $theirs = $this->company(['name' => 'Omega Textiles']);
        $this->loginAs('hr-manager', $mine);
        CompanyContext::set($mine->id);

        Livewire::test(HireWizard::class)
            ->assertSet('companyId', $mine->id)
            ->assertDontSeeHtml('wire:model="companyId"')
            ->assertDontSee('Omega Textiles');

        $this->assertNotNull($theirs);
    }

    public function test_tampered_company_id_is_replaced_by_session_company(): void
    {
        $mine = $this->company();
        $theirs = $this->company();
        $this->loginAs('hr-manager', $mine);
        CompanyContext::set($mine->id);

        Livewire::test(HireWizard::class)
            ->set('companyId', $theirs->id)->set('nic', '853400937V')->call('next')
            ->assertHasNoErrors(['companyId'])
            ->assertSet('companyId', $mine->id)
            ->assertSet('step', 2);
    }

    public function test_entering_nic_autofills_date_of_birth_gender_and_resign_date(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->assertSet('identityReady', false)
            ->set('nic', '853400937V')
            ->assertSet('dateOfBirth', '1985-12-05')
            ->assertSet('gender', 'MALE')
            ->assertSet('identityLocked', true)
            ->assertSet('identityReady', true)
            ->assertSee('2045-12-05');
    }

    public function test_form_stays_locked_when_nic_belongs_to_active_employee(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(HireWizard::class)
            ->set('companyId', $e->company_id)
            ->set('nic', $e->person->nic)
            ->assertSet('identityReady', false)
            ->assertSee('already employed')
            ->assertSeeHtml('hire-locked');
    }

    public function test_entering_complete_invalid_nic_shows_format_error(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('nic', '999999999V')
            ->assertHasErrors(['nic'])
            ->assertSet('identityLocked', false);
    }

    public function test_entering_nic_of_active_employee_shows_duplicate_without_lookup(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(HireWizard::class)
            ->set('companyId', $e->company_id)
            ->set('nic', $e->person->nic)
            ->assertSee('already employed')
            ->assertSee($e->employee_no)
            ->assertSet('alreadyEmployedId', $e->id);
    }

    public function test_twelve_digit_and_legacy_ten_digit_nic_are_same_duplicate(): void
    {
        $c = $this->company();
        $p = $this->person([
            'nic' => '199980711863',
            'nic_as_entered' => '199980711863',
            'date_of_birth' => '1999-11-02',
            'gender' => 'FEMALE',
        ]);
        $e = $this->hired('2024-01-01', $c, p: $p);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('nic', '9980711863V')
            ->assertSee('already employed')
            ->assertSee($e->employee_no)
            ->assertSet('alreadyEmployedId', $e->id);
    }

    public function test_invalid_nic_stays_on_step_one(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '12345')->call('next')
            ->assertSet('step', 1)
            ->assertHasErrors(['nic']);
    }

    public function test_nic_is_required_even_when_passport_is_set(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)
            ->set('nic', '')
            ->set('passportNo', 'N1234567')
            ->call('next')
            ->assertSet('step', 1)
            ->assertHasErrors(['nic']);
    }

    public function test_user_without_create_permission_cannot_hire(): void
    {
        $c = $this->company();
        $user = User::factory()->forCompanies([$c])->withPermissions('employee.view')->create(['must_change_password' => false]);
        $this->actingAs($user);

        Livewire::test(HireWizard::class)->call('hire')->assertForbidden();
    }

    public function test_hire_saves_pay_components_with_amounts(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 700]);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->assertSeeHtml('Search allowance or deduction')
            ->assertSeeHtml('searchableSelect')
            ->assertSee('Salary details')
            ->set('performanceAmount', '20000.00')
            ->set('travelAmount', '10000.00')
            ->set('payDraftCode', 'HOSTEL')
            ->set('payDraftAmount', '1500.00')
            ->call('addPayComponentDraft')
            ->assertCount('earningComponents', 2)
            ->assertCount('deductionComponents', 1)
            ->assertSee('Performance allowance')
            ->assertSee('Travel allowance')
            ->call('next')
            ->assertSet('step', 5)
            ->assertSee('Performance allowance 20,000.00')
            ->assertSee('Travel allowance 10,000.00')
            ->assertSee('Hostel 1,500.00')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $components = app(CompensationService::class)->componentsOn($e, '2026-12-01');
        $this->assertSame(['PERF', 'TRAVEL', 'HOSTEL'], $components->pluck('payComponent.code')->all());
        $this->assertSame(['20000.00', '10000.00', '1500.00'], $components->pluck('amount')->map(fn ($a) => number_format((float) $a, 2, '.', ''))->all());
    }

    public function test_hire_without_extra_pay_components_still_passes(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 701]);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)->call('hire')->assertHasNoErrors()->assertRedirect();

        $e = Employment::sole();
        $this->assertTrue(app(CompensationService::class)->componentsOn($e, '2026-12-01')->isEmpty());
    }

    public function test_invalid_or_duplicate_pay_components_block_step_four(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('earningComponents', [
                ['code' => 'PERF', 'amount' => '0'],
            ])
            ->call('next')
            ->assertSet('step', 4)
            ->assertHasErrors(['earningComponents.0.amount']);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('earningComponents', [
                ['code' => 'PERF', 'amount' => '20000.00'],
                ['code' => 'PERF', 'amount' => '15000.00'],
            ])
            ->call('next')
            ->assertSet('step', 4)
            ->assertHasErrors(['earningComponents.1.code']);
    }

    public function test_cascading_department_selects_section_as_org_unit(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Operations',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'parent_id' => $department->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Cutting',
        ]);
        $a = $this->asg($c, ['org_unit_id' => $section->id]);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields() as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $department->id)
            ->assertSet('sectionId', null)
            ->assertSet('orgUnitId', null)
            ->assertSee('Section')
            ->assertSee('Subsection')
            ->set('sectionId', $section->id)
            ->assertSet('orgUnitId', $section->id)
            ->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)
            ->call('next')
            ->assertSet('step', 4)
            ->assertSet('orgUnitId', $section->id)
            ->assertSet('sectionId', $section->id);
    }

    public function test_cascading_section_selects_subsection_as_org_unit(): void
    {
        $this->seedHireLookups();
        $c = $this->company();
        $department = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'type' => OrgUnitType::DEPARTMENT,
            'name' => 'Production',
        ]);
        $section = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'parent_id' => $department->id,
            'type' => OrgUnitType::SECTION,
            'name' => 'Sewing',
        ]);
        $subsection = OrgUnit::factory()->create([
            'company_id' => $c->id,
            'parent_id' => $section->id,
            'type' => OrgUnitType::SUBSECTION,
            'name' => 'Line A',
        ]);
        $a = $this->asg($c, ['org_unit_id' => $subsection->id]);
        $categoryId = $this->employeeCategoryId();
        $this->loginAs('hr-manager', $c);
        $this->travelTo('2026-12-01');

        $component = Livewire::test(HireWizard::class)
            ->set('companyId', $c->id)->set('nic', '853400937V')->call('next');

        foreach ($this->requiredPersonalFields() as $property => $value) {
            $component->set($property, $value);
        }

        $component->call('next')
            ->set('type', 'PERMANENT')->set('hireDate', '2026-12-01')->set('attendanceActive', false)
            ->set('employeeCategoryId', $categoryId)
            ->set('departmentId', $department->id)
            ->set('sectionId', $section->id)
            ->assertSet('orgUnitId', null)
            ->set('subsectionId', $subsection->id)
            ->assertSet('orgUnitId', $subsection->id)
            ->set('designationId', $a['designation_id'])
            ->set('shiftId', $this->shift()->id)
            ->call('next')
            ->assertSet('step', 4)
            ->assertSet('orgUnitId', $subsection->id);
    }

    public function test_comma_formatted_amounts_round_trip_on_hire(): void
    {
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 720]);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('basicSalary', '55000')
            ->assertSet('basicSalary', '55,000')
            ->set('basicSalary', '55,000.5')
            ->assertSet('basicSalary', '55,000.5')
            ->set('isCash', true)
            ->call('next')
            ->assertSet('step', 5)
            ->assertSee('55,000.50')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $this->assertSame('55000.50', app(CompensationService::class)->on($e, $e->hire_date)->basic_salary);
    }

    public function test_attendance_tier_option_shows_base_amount(): void
    {
        AttendanceAllowanceTier::factory()->create([
            'code' => 'T1',
            'name' => 'Tier 1',
            'base_amount' => '5000.00',
            'per_day_rate' => '1000.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->set('step', 4)
            ->assertSee('T1 — 5,000');
    }

    public function test_device_group_defaults_to_d01_and_is_hidden_on_the_form(): void
    {
        $c = $this->company();
        DeviceGroup::factory()->create(['code' => 'D01', 'name' => 'main']);
        $this->loginAs('hr-manager', $c);

        Livewire::test(HireWizard::class)
            ->assertSet('deviceGroup', 'D01')
            ->assertDontSeeHtml('Search device group')
            ->set('attendanceActive', false)
            ->assertSet('deviceGroup', '')
            ->set('attendanceActive', true)
            ->assertSet('deviceGroup', 'D01');
    }

    public function test_device_group_must_exist_on_the_master_list(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('attendanceActive', true)
            ->assertSet('deviceGroup', 'D01')
            ->set('deviceUserId', 99)
            ->call('next')
            ->assertSet('step', 4)
            ->assertHasErrors(['deviceGroup']);
    }

    public function test_duplicate_fingerprint_id_fails_on_step_four(): void
    {
        $c = $this->company();
        DeviceGroup::factory()->create(['code' => 'D01', 'name' => 'main']);
        $existing = $this->hired('2026-01-01', $c);
        BiometricEnrolment::factory()->create([
            'employment_id' => $existing->id,
            'device_group' => 'D01',
            'device_user_id' => 116,
            'valid_from' => '2026-01-01',
            'valid_to' => null,
        ]);
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('attendanceActive', true)
            ->assertSet('deviceGroup', 'D01')
            ->set('deviceUserId', 116)
            ->call('next')
            ->assertSet('step', 4)
            ->assertHasErrors(['deviceUserId']);
    }

    public function test_hostel_available_loads_pay_rate_amount_and_saves_flag_only(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 710]);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();
        app(PayRateService::class)->create([
            'company_id' => $c->id,
            'pay_component_id' => $hostel->id,
            'amount' => '2500.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('hostelAvailable', true)
            ->assertSet('hostelPaidAmount', '2,500.00')
            ->call('next')
            ->assertSet('step', 5)
            ->assertSee('2,500.00')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $this->assertTrue($e->hostel_available);
        $this->assertFalse($e->food_breakfast);
        $this->assertFalse($e->food_lunch);
        $this->assertFalse($e->food_dinner);
        $this->assertTrue(app(CompensationService::class)->componentsOn($e, '2026-12-01')->isEmpty());
    }

    public function test_hostel_unchecked_clears_rate_amount_and_saves_false_flag(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 711]);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $hostel = PayComponent::query()->where('code', 'HOSTEL')->firstOrFail();
        app(PayRateService::class)->create([
            'company_id' => $c->id,
            'pay_component_id' => $hostel->id,
            'amount' => '1500.00',
            'effective_from' => '2026-01-01',
            'status' => 'ACTIVE',
        ]);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('hostelAvailable', true)
            ->assertSet('hostelPaidAmount', '1,500.00')
            ->set('hostelAvailable', false)
            ->assertSet('hostelPaidAmount', '')
            ->call('next')
            ->assertSet('step', 5)
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $this->assertFalse($e->hostel_available);
        $this->assertTrue(app(CompensationService::class)->componentsOn($e, '2026-12-01')->isEmpty());
    }

    public function test_meal_checkboxes_load_pay_rates_and_persist_on_employment(): void
    {
        $this->seed(PayComponentSeeder::class);
        $c = $this->company(['employee_no_prefix' => 'ECW', 'next_employee_seq' => 712]);
        $this->loginAs('hr-manager', $c);
        CompanyContext::set($c->id);

        $rates = app(PayRateService::class);
        foreach (['BREAKFAST' => '300.00', 'LUNCH' => '400.00'] as $code => $amount) {
            $component = PayComponent::query()->where('code', $code)->firstOrFail();
            $rates->create([
                'company_id' => $c->id,
                'pay_component_id' => $component->id,
                'amount' => $amount,
                'effective_from' => '2026-01-01',
                'status' => 'ACTIVE',
            ]);
        }

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('foodBreakfast', true)
            ->set('foodLunch', true)
            ->set('foodDinner', false)
            ->assertSet('breakfastAmount', '300.00')
            ->assertSet('lunchAmount', '400.00')
            ->assertSet('dinnerAmount', '')
            ->assertSet('mealsAmount', '700.00')
            ->assertSee('Meals')
            ->assertSee('700.00')
            ->call('next')
            ->assertSet('step', 5)
            ->assertSee('300.00')
            ->assertSee('400.00')
            ->assertSee('700.00')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $this->assertFalse($e->hostel_available);
        $this->assertTrue($e->food_breakfast);
        $this->assertTrue($e->food_lunch);
        $this->assertFalse($e->food_dinner);
    }

    public function test_hire_saves_super_ot_rate_and_review_shows_it(): void
    {
        $c = $this->company();
        $this->loginAs('hr-manager', $c);

        $this->walkToReview((string) $c->id)
            ->set('step', 4)
            ->set('superOtRate', '100.00')
            ->assertSee('Super OT Rate')
            ->assertSee('100.00')
            ->assertViewHas('salarySummaryRows', function (array $rows): bool {
                foreach ($rows as $row) {
                    if (($row['label'] ?? '') === 'Super OT Rate' && ($row['amount'] ?? '') === '100.00') {
                        return true;
                    }
                }

                return false;
            })
            ->call('next')
            ->assertSee('Super OT Rate')
            ->assertSee('100.00')
            ->call('hire')
            ->assertHasNoErrors()
            ->assertRedirect();

        $e = Employment::sole();
        $this->assertSame('100.00', app(CompensationService::class)->on($e, $e->hire_date)->super_ot_rate);
    }
}
