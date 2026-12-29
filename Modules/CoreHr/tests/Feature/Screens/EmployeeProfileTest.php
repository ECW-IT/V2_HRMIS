<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use Database\Seeders\ApprovalDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Database\Seeders\RegionSeeder;
use Modules\CoreHr\Database\Seeders\RelationshipSeeder;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Livewire\EmployeeProfile;
use Modules\CoreHr\Livewire\Tabs\Bank;
use Modules\CoreHr\Livewire\Tabs\Personal;
use Modules\CoreHr\Models\PersonContact;
use Modules\CoreHr\Models\PersonDependent;
use Modules\CoreHr\Models\PersonEmergencyContact;
use Modules\CoreHr\Models\PersonExperience;
use Modules\CoreHr\Models\PersonQualification;
use Modules\CoreHr\Services\BankAccountService;
use Modules\CoreHr\Services\EmploymentRequestService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Models\Designation;
use Modules\Workflow\Models\ApprovalRequest;
use Modules\Workflow\Services\ApprovalService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_profile_of_another_company_returns_404(): void
    {
        $mine = $this->company();
        $theirs = $this->hired(c: $this->company());
        $this->loginAs('hr-officer', $mine);

        $this->get(route('employees.show', $theirs))->assertNotFound();
    }

    public function test_profile_needs_employee_view(): void
    {
        $e = $this->hired();
        $user = User::factory()->forCompanies([$e->company])->create(['must_change_password' => false]);

        $this->actingAs($user)->get(route('employees.show', $e))->assertForbidden();
    }

    public function test_profile_shows_header_and_summary(): void
    {
        $e = $this->hired();
        $assignment = $e->currentAssignment();
        $this->loginAs('hr-officer', $e->company);

        $this->get(route('employees.show', $e))
            ->assertOk()
            ->assertSee($e->employee_no)
            ->assertSee($e->epf_no)
            ->assertDontSeeHtml('wire:model="employeeNo"')
            ->assertDontSeeHtml('wire:model="epfNo"')
            ->assertSee($e->person->name_with_initials)
            ->assertSee($assignment->designation->name)
            ->assertSee('Hire date / join date')
            ->assertSee('Fingerprint')
            ->assertSee('Personal details')
            ->assertSee($e->person->nic)
            ->assertSee('Module flags')
            ->assertDontSeeHtml('wire:model="staffWorkCategoryId"')
            ->assertDontSeeHtml('wire:model.live="hrmisActive"');
    }

    public function test_profile_shows_the_flash_message(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-officer', $e->company);

        $this->withSession(['success' => 'Hired as ECW412.'])
            ->get(route('employees.show', $e))
            ->assertSee('Hired as ECW412.');
    }

    public function test_personal_bank_and_documents_tabs_are_not_on_the_profile(): void
    {
        $e = $this->hired();
        $this->loginAs('payroll-officer', $e->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertDontSeeHtml("wire:click=\"selectTab('personal')\"")
            ->assertDontSeeHtml("wire:click=\"selectTab('bank')\"")
            ->assertDontSeeHtml("wire:click=\"selectTab('documents')\"")
            ->set('tab', 'bank')
            ->assertSet('tab', 'summary')
            ->set('tab', 'personal')
            ->assertSet('tab', 'summary')
            ->set('tab', 'documents')
            ->assertSet('tab', 'summary');
    }

    public function test_leave_time_readiness_and_audit_tab_buttons_are_hidden(): void
    {
        $e = $this->hired();
        $this->loginAs('super-admin', $e->company);

        $profile = Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertSeeHtml("wire:click=\"selectTab('summary')\"")
            ->assertSeeHtml("wire:click=\"selectTab('history')\"");

        foreach (['leave', 'time', 'readiness', 'audit'] as $tab) {
            $profile->assertDontSeeHtml("wire:click=\"selectTab('{$tab}')\"");
        }
    }

    public function test_history_tab_lists_events_newest_first(): void
    {
        $e = $this->hired('2026-01-01');
        app(EmploymentService::class)->changeAssignment($e, '2026-06-01', ['designation_id' => Designation::factory()->create()->id], 'Promotion');

        $this->loginAs('hr-officer', $e->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->set('tab', 'history')
            ->assertSee('History log')
            ->assertSee('Effective date')
            ->assertSee('Old value')
            ->assertSee('New value')
            ->assertSeeInOrder(['Assignment change', 'Hire'])
            ->assertSee('Promotion')
            ->assertSee('Designation');
    }

    public function test_other_employments_of_the_person_are_listed_only_when_visible(): void
    {
        $this->travelTo('2026-12-01');
        $a = $this->company();
        $b = $this->company();
        $old = $this->hired('2024-03-01', $a);
        $new = app(EmploymentService::class)->transferToSisterCompany($old, $b, '2026-11-30', $this->asg($b), ['epf_no' => '77']);

        $this->loginAs('hr-manager', $a, $b);
        Livewire::test(EmployeeProfile::class, ['employment' => $new])->assertSee($old->employee_no);
        Livewire::test(EmployeeProfile::class, ['employment' => $old->fresh()])->assertSee($new->employee_no);

        $this->loginAs('hr-manager', $b);
        Livewire::test(EmployeeProfile::class, ['employment' => $new])->assertDontSee($old->employee_no);
    }

    public function test_pending_requests_bar_is_shown(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired('2026-06-01');
        $officer = $this->loginAs('hr-officer', $e->company);
        $designation = Designation::factory()->create();

        app(EmploymentRequestService::class)->request($officer, 'CHANGE_ASSIGNMENT', $e, ['from' => '2026-09-01', 'changes' => ['designation_id' => $designation->id], 'reason' => 'Promotion']);
        app(EmploymentRequestService::class)->request($officer, 'CHANGE_ASSIGNMENT', $e, ['from' => '2026-10-01', 'changes' => ['designation_id' => Designation::factory()->create()->id], 'reason' => 'Promotion']);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertSee('2 changes are waiting for approval.');
    }

    public function test_no_pending_bar_when_nothing_is_waiting(): void
    {
        $e = $this->hired('2026-06-01');
        $this->loginAs('hr-officer', $e->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertDontSee('waiting for approval');
    }

    public function test_audit_tab_needs_audit_view(): void
    {
        $e = $this->hired();
        app(BankAccountService::class)->set($e, $this->account());

        $this->loginAs('hr-officer', $e->company);
        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->set('tab', 'audit')
            ->assertDontSee('Audit');

        $this->loginAs('auditor', $e->company);
        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->set('tab', 'audit')
            ->assertSet('tab', 'audit')
            ->assertSee('CREATED')
            ->assertSee('***5678')
            ->assertDontSee('0012345678');
    }

    public function test_attendance_tab_is_not_shown(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-officer', $e->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertDontSeeHtml("wire:click=\"selectTab('attendance')\"");

        $user = User::factory()->forCompanies([$e->company])->withPermissions('employee.view')->create(['must_change_password' => false]);
        $this->actingAs($user);
        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->assertDontSeeHtml("wire:click=\"selectTab('attendance')\"");
    }

    public function test_readiness_tab_lists_todays_issues(): void
    {
        $e = $this->hired();
        $this->loginAs('hr-officer', $e->company);

        Livewire::test(EmployeeProfile::class, ['employment' => $e])
            ->set('tab', 'readiness')
            ->assertSee('HR004');
    }

    public function test_personal_tab_sends_changes_for_approval_for_an_officer(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        $this->loginAs('hr-officer', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->set('callingName', 'Sunil')
            ->call('save')
            ->assertSee('Sent for approval');

        $this->assertNull($e->person->fresh()->calling_name);
    }

    public function test_personal_tab_sends_changes_for_approval_for_a_manager(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->set('callingName', 'Sunil')
            ->call('save')
            ->assertSee('Sent for approval');

        $this->assertNull($e->person->fresh()->calling_name);

        $approver = User::factory()
            ->forCompanies([$e->company])
            ->withRole('super-admin')
            ->create(['must_change_password' => false]);
        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), $approver);
        $this->assertSame('Sunil', $e->person->fresh()->calling_name);
    }

    public function test_personal_save_sends_only_the_edited_field(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $person = $this->person([
            'first_name' => 'Kamal',
            'middle_name' => 'Nimal',
            'last_name' => 'Perera',
            'name_with_initials' => 'K. N. Perera',
        ]);
        $e = $this->hired(p: $person);
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->set('callingName', 'Sunil')
            ->call('save')
            ->assertSee('Sent for approval');

        $request = ApprovalRequest::canonical()->sole();
        $this->assertSame(['calling_name' => 'Sunil'], $request->payload['person']);

        $approver = User::factory()
            ->forCompanies([$e->company])
            ->withRole('super-admin')
            ->create(['must_change_password' => false]);
        app(ApprovalService::class)->approve($request, $approver);

        $fresh = $e->person->fresh();
        $this->assertSame('Sunil', $fresh->calling_name);
        $this->assertSame('Kamal', $fresh->first_name);
        $this->assertSame('Nimal', $fresh->middle_name);
        $this->assertSame('Perera', $fresh->last_name);
        $this->assertSame('K. N. Perera', $fresh->name_with_initials);
    }

    public function test_personal_save_with_no_edits_does_not_change_the_name(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $person = $this->person([
            'first_name' => 'Kamal',
            'middle_name' => 'Nimal',
            'last_name' => 'Perera',
            'name_with_initials' => 'K. N. Perera',
        ]);
        $e = $this->hired(p: $person);
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('save')
            ->assertSee('Nothing was changed.');

        $this->assertSame(0, ApprovalRequest::query()->count());
        $fresh = $e->person->fresh();
        $this->assertSame('Nimal', $fresh->middle_name);
        $this->assertSame('Perera', $fresh->last_name);
    }

    public function test_personal_tab_saves_region_and_arrive_work_from(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->seed(RegionSeeder::class);
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->set('drivingLicenceNo', 'B7654321')
            ->set('landlineNo', '0111111111')
            ->set('officeNo', '0112222222')
            ->set('region', 'Hindu')
            ->set('arriveWorkFrom', ArriveWorkFrom::HOME->value)
            ->call('save')
            ->assertSee('Sent for approval');

        $approver = User::factory()
            ->forCompanies([$e->company])
            ->withRole('super-admin')
            ->create(['must_change_password' => false]);
        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), $approver);

        $person = $e->person->fresh();
        $this->assertSame('B7654321', $person->driving_licence_no);
        $this->assertSame('0111111111', $person->landline_no);
        $this->assertSame('0112222222', $person->office_no);
        $this->assertSame('Hindu', $person->region);
        $this->assertSame(ArriveWorkFrom::HOME, $person->arrive_work_from);
    }

    public function test_personal_tab_viewer_cannot_mutate_sub_records(): void
    {
        $e = $this->hired();
        $user = User::factory()->forCompanies([$e->company])->withPermissions('employee.view')->create(['must_change_password' => false]);
        $this->actingAs($user);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openAddEmergency')
            ->assertForbidden();
    }

    public function test_bank_change_waits_for_approval_then_applies(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        [$bank, $branch] = $this->bankWithBranch();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Bank::class, ['employment' => $e])
            ->set('bankId', $bank->id)
            ->set('bankBranchId', $branch->id)
            ->set('accountNo', '0012345678')
            ->set('accountName', 'N. Perera')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Sent for approval');

        $this->assertNull(app(BankAccountService::class)->on($e, $e->hire_date->toDateString()));

        app(ApprovalService::class)->approve(ApprovalRequest::canonical()->sole(), auth()->user());

        $on = max(now(config('app.timezone'))->toDateString(), $e->hire_date->toDateString());
        $this->assertSame('0012345678', app(BankAccountService::class)->on($e, $on)->account_no);
    }

    public function test_personal_tab_can_add_edit_and_remove_sub_records(): void
    {
        $this->seed(RelationshipSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openAddEmergency')
            ->set('childName', 'Kamala')
            ->set('childRelationship', 'Wife')
            ->set('childPhone', '0771234567')
            ->set('childAddress', 'Colombo')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertNull(PersonEmergencyContact::query()->where('person_id', $e->person_id)->first());
        $this->approvePending();

        $emergency = PersonEmergencyContact::query()->where('person_id', $e->person_id)->first();
        $this->assertNotNull($emergency);
        $this->assertSame('Kamala', $emergency->name);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openEditEmergency', $emergency->id)
            ->set('childPhone', '0779999999')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertSame('0771234567', $emergency->fresh()->phone);
        $this->approvePending();
        $this->assertSame('0779999999', $emergency->fresh()->phone);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openAddDependent')
            ->set('childName', 'Nimal')
            ->set('childRelationship', 'Son')
            ->set('childDateOfBirth', '2015-04-01')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertNull(PersonDependent::query()->where('person_id', $e->person_id)->first());
        $this->approvePending();

        $dependent = PersonDependent::query()->where('person_id', $e->person_id)->first();
        $this->assertNotNull($dependent);
        $this->assertSame('Nimal', $dependent->name);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openEditDependent', $dependent->id)
            ->set('childRelationship', 'Daughter')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertSame('Son', $dependent->fresh()->relationship);
        $this->approvePending();
        $this->assertSame('Daughter', $dependent->fresh()->relationship);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openAddQualification')
            ->set('childType', 'Degree')
            ->set('childInstitute', 'University of Colombo')
            ->set('childTitle', 'BSc')
            ->set('childYear', '2018')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertNull(PersonQualification::query()->where('person_id', $e->person_id)->first());
        $this->approvePending();

        $qualification = PersonQualification::query()->where('person_id', $e->person_id)->first();
        $this->assertNotNull($qualification);
        $this->assertSame('BSc', $qualification->title);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openEditQualification', $qualification->id)
            ->set('childTitle', 'BSc Hons')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertSame('BSc', $qualification->fresh()->title);
        $this->approvePending();
        $this->assertSame('BSc Hons', $qualification->fresh()->title);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openAddExperience')
            ->set('childEmployer', 'Acme Ltd')
            ->set('childJobTitle', 'Clerk')
            ->set('childFromDate', '2019-01-01')
            ->set('childToDate', '2021-12-31')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertNull(PersonExperience::query()->where('person_id', $e->person_id)->first());
        $this->approvePending();

        $experience = PersonExperience::query()->where('person_id', $e->person_id)->first();
        $this->assertNotNull($experience);
        $this->assertSame('Acme Ltd', $experience->employer);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openEditExperience', $experience->id)
            ->set('childJobTitle', 'Senior clerk')
            ->call('saveChild')
            ->assertSee('Sent for approval');

        $this->assertSame('Clerk', $experience->fresh()->job_title);
        $this->approvePending();
        $this->assertSame('Senior clerk', $experience->fresh()->job_title);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('removeChild', 'emergency', $emergency->id)
            ->call('removeChild', 'dependent', $dependent->id)
            ->call('removeChild', 'qualification', $qualification->id)
            ->call('removeChild', 'experience', $experience->id)
            ->assertSee('Sent for approval');

        $this->assertDatabaseHas('person_emergency_contacts', ['id' => $emergency->id]);
        $this->assertDatabaseHas('person_dependents', ['id' => $dependent->id]);
        $this->assertDatabaseHas('person_qualifications', ['id' => $qualification->id]);
        $this->assertDatabaseHas('person_experience', ['id' => $experience->id]);

        foreach (ApprovalRequest::canonical()->where('status', 'PENDING')->get() as $request) {
            app(ApprovalService::class)->approve($request, auth()->user());
        }

        $this->assertDatabaseMissing('person_emergency_contacts', ['id' => $emergency->id]);
        $this->assertDatabaseMissing('person_dependents', ['id' => $dependent->id]);
        $this->assertDatabaseMissing('person_qualifications', ['id' => $qualification->id]);
        $this->assertDatabaseMissing('person_experience', ['id' => $experience->id]);
    }

    public function test_personal_tab_can_update_and_remove_contacts(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        $contact = PersonContact::factory()->create([
            'person_id' => $e->person_id,
            'type' => 'MOBILE',
            'value' => '0771111111',
            'is_primary' => true,
        ]);
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('openEditContact', $contact->id)
            ->set('newContactValue', '0779999999')
            ->call('saveContact')
            ->assertSee('Sent for approval');

        $this->assertSame('0771111111', $contact->fresh()->value);
        $this->approvePending();
        $this->assertSame('0779999999', $contact->fresh()->value);

        Livewire::test(Personal::class, ['employment' => $e])
            ->call('removeContact', $contact->id)
            ->assertSee('Sent for approval');

        $this->assertDatabaseHas('person_contacts', ['id' => $contact->id]);
        $this->approvePending();
        $this->assertDatabaseMissing('person_contacts', ['id' => $contact->id]);
    }

    public function test_personal_tab_contact_number_field_sends_mobile_for_approval(): void
    {
        $this->seed(ApprovalDefinitionSeeder::class);
        $e = $this->hired();
        $contact = PersonContact::factory()->create([
            'person_id' => $e->person_id,
            'type' => 'MOBILE',
            'value' => '0771111111',
            'is_primary' => true,
        ]);
        $this->loginAs('hr-manager', $e->company);

        Livewire::test(Personal::class, ['employment' => $e])
            ->assertSet('mobile', '0771111111')
            ->assertSee('Contact number')
            ->set('mobile', '0772222333')
            ->call('save')
            ->assertSee('Sent for approval');

        $this->assertSame('0771111111', $contact->fresh()->value);
        $this->approvePending();
        $this->assertSame('0772222333', $contact->fresh()->value);
    }

    public function test_profile_shows_super_ot_rate_only_with_compensation_view(): void
    {
        $e = $this->paid('2026-01-01', comp: ['super_ot_rate' => '100.00']);

        $this->loginAs('hr-manager', $e->company);
        $this->get(route('employees.show', $e))
            ->assertOk()
            ->assertSee('Super OT Rate')
            ->assertSee('100.00');

        $this->loginAs('hr-officer', $e->company);
        $this->get(route('employees.show', $e))
            ->assertOk()
            ->assertDontSee('Super OT Rate')
            ->assertDontSee('100.00');
    }

    public function test_profile_hides_zero_allowances_except_the_required_fields(): void
    {
        $e = $this->paid('2026-01-01', components: ['TRAVEL' => '0.00', 'SPECIAL' => '0.00', 'HOSTEL' => '1500.00', 'INCENTIVE_1' => '2500.00']);
        app(BankAccountService::class)->set($e, $this->account());
        $this->loginAs('hr-manager', $e->company);

        $this->get(route('employees.show', $e))
            ->assertOk()
            ->assertSeeInOrder(['Basic salary', 'OT rate mode', 'OT rate', 'Super OT Rate', 'Attendance Allowance', 'Performance allowance', 'Travel allowance', 'Incentive I', 'Account no.'])
            ->assertSee('2,500.00')
            ->assertDontSeeHtml('>Special allowance</td>')
            ->assertDontSeeHtml('>Hostel</td>')
            ->assertDontSeeHtml('>Deductions</td>')
            ->assertDontSeeHtml('>Account name</td>');
    }

    private function approvePending(): void
    {
        $request = ApprovalRequest::query()->where('status', 'PENDING')->latest('id')->firstOrFail();
        app(ApprovalService::class)->approve($request, auth()->user());
    }
}
