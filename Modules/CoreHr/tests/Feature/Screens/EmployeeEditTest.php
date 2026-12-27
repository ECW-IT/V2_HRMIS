<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Livewire\EmployeeEdit;
use Modules\CoreHr\Livewire\Tabs\Bank;
use Modules\CoreHr\Livewire\Tabs\EditEmploymentStep;
use Modules\CoreHr\Livewire\Tabs\Personal;
use Modules\CoreHr\Models\PersonEmergencyContact;
use Modules\CoreHr\Services\BankAccountService;
use Modules\CoreHr\Services\EmploymentService;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Livewire\EmployeeCompensationPanel;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class EmployeeEditTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_edit_page_needs_employee_update(): void
    {
        $e = $this->hired();
        $user = User::factory()->forCompanies([$e->company_id])->withPermissions('employee.view')->create([
            'must_change_password' => false,
        ]);

        $this->actingAs($user)
            ->get(route('employees.edit', $e))
            ->assertForbidden();
    }

    public function test_edit_page_shows_profile_sections_and_approval_flow(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);

        $this->loginAs('hr-officer', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->assertSee('Edit employee')
            ->assertSee($active->employee_no)
            ->assertSee('Personal details')
            ->assertSee('Employment details')
            ->assertSee('Salary details')
            ->assertSee('Full name')
            ->assertSee('NIC')
            ->assertSeeHtml('wire:model.live.debounce.400ms="fullName"')
            ->assertSeeHtml('wire:model.live.debounce.400ms="nic"')
            ->assertSee('Update')
            ->assertDontSee('Next section')
            ->call('saveEditForm')
            ->assertSet('showApprovalModal', true)
            ->assertSet('previewPending', false)
            ->assertSee('Year')
            ->assertSee('Month')
            ->assertSee('Reason')
            ->set('approvalReason', 'Correction')
            ->call('confirmSaveForApproval')
            ->assertSet('showApprovalModal', false);
    }

    public function test_edit_page_shows_compensation_when_permitted(): void
    {
        $a = $this->company();
        $active = $this->paid('2026-01-01', $a);

        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->assertSee('Salary details')
            ->assertSee('Super OT Rate')
            ->assertSee('Employment details')
            ->assertSee('Update')
            ->assertSee('Back to list');
    }

    public function test_edit_page_hides_compensation_without_permission(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);

        $user = User::factory()->forCompanies([$a])->withPermissions(
            'employee.view',
            'employee.update',
            'employee.bank.view',
            'employee.bank.manage',
        )->create(['must_change_password' => false]);
        $this->actingAs($user);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->assertSee('No permission to view compensation.')
            ->assertSee('Update')
            ->assertSee('Back to list');
    }

    public function test_confirm_save_uses_the_entered_effective_year_and_month(): void
    {
        $this->travelTo('2026-12-19');

        $a = $this->company();
        $active = $this->hired(c: $a);

        $this->loginAs('hr-officer', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->set('previewExpected', 1)
            ->call('receiveEditPreview', [[
                'field' => 'basic_salary',
                'label' => 'Basic salary',
                'old' => '45000.00',
                'new' => '350000.00',
            ]])
            ->assertSee('Year')
            ->assertSee('Month')
            ->assertDontSeeHtml('type="date"')
            ->set('approvalEffectiveYear', '2027')
            ->set('approvalEffectiveMonth', '1')
            ->set('approvalReason', 'Increment')
            ->call('confirmSaveForApproval')
            ->assertHasNoErrors()
            ->assertDispatched('save-edit-form', reason: 'Increment', effectiveDate: '2027-01-01');
    }

    public function test_confirm_collected_edit_sends_changes_for_approval(): void
    {
        $this->travelTo('2026-12-19');

        $a = $this->company();
        $active = $this->hired(c: $a);
        $this->loginAs('hr-officer', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->call('confirmCollectedEdit', [[
                'field' => 'calling_name',
                'label' => 'Calling name',
                'old' => 'Ann',
                'new' => 'Annie',
            ]], 'Name correction', '2027', '1')
            ->assertHasNoErrors()
            ->assertSet('showApprovalModal', false)
            ->assertDispatched('save-edit-form', reason: 'Name correction', effectiveDate: '2027-01-01');
    }

    public function test_employment_regulations_confirm_hides_effective_date(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);

        $this->loginAs('hr-officer', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->assertSee('Employment Regulations')
            ->set('previewExpected', 1)
            ->call('receiveEditPreview', [[
                'field' => 'staff_work_category_id',
                'label' => 'Employment Regulations',
                'old' => 'Shop And Office',
                'new' => 'Wages Board',
            ]])
            ->assertSet('showApprovalModal', true)
            ->assertSee('Employment Regulations')
            ->assertSee('Shop And Office')
            ->assertSee('Wages Board')
            ->assertSee('Reason')
            ->assertDontSee('Effective date')
            ->set('approvalReason', 'Moved to wages')
            ->call('confirmSaveForApproval')
            ->assertHasNoErrors()
            ->assertSet('showApprovalModal', false);
    }

    public function test_update_with_no_edits_shows_nothing_was_changed(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->call('saveEditForm')
            ->assertSet('showApprovalModal', true)
            ->assertSet('previewPending', false)
            ->assertSee('Nothing was changed.')
            ->assertSeeHtml('disabled');
    }

    public function test_update_shows_employment_regulations_change(): void
    {
        $a = $this->company();
        $shop = StaffWorkCategory::factory()->create(['code' => 'SHO', 'name' => 'Shop and Office']);
        $wages = StaffWorkCategory::factory()->create(['code' => 'WBO', 'name' => 'Wages Board']);
        $active = $this->hired(c: $a);
        $active->update(['staff_work_category_id' => $shop->id]);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $active->fresh(),
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('staffWorkCategoryId', $wages->id)
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Employment Regulations'
                    && $row['old'] === 'Shop and Office'
                    && $row['new'] === 'Wages Board');
            });

        Livewire::test(EmployeeEdit::class, ['employment' => $active->fresh()])
            ->call('receiveEditPreview', [[
                'field' => 'staff_work_category_id',
                'label' => 'Employment Regulations',
                'old' => 'Shop and Office',
                'new' => 'Wages Board',
            ]])
            ->assertSee('Shop and Office')
            ->assertSee('Wages Board')
            ->assertDontSee('Nothing was changed.');
    }

    public function test_update_shows_salary_allowance_change(): void
    {
        $a = $this->company();
        $active = $this->paid('2026-01-01', $a, [], ['PERF' => '5000.00']);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $active,
            'profileSheet' => true,
        ])
            ->set('performanceAmount', '7500.00')
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Performance allowance'
                    && $row['old'] === '5000.00'
                    && $row['new'] === '7500.00');
            });
    }

    public function test_update_shows_bank_account_change(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        [$bank, $branch] = $this->bankWithBranch();
        app(BankAccountService::class)->set($active, $this->account([
            'bank_id' => $bank->id,
            'bank_branch_id' => $branch->id,
            'account_no' => '0012345678',
        ]));
        $this->loginAs('hr-manager', $a);

        Livewire::test(Bank::class, ['employment' => $active->fresh()])
            ->set('accountNo', '0098765432')
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Account no.'
                    && $row['old'] === '0012345678'
                    && $row['new'] === '0098765432');
            });
    }

    public function test_edit_page_passes_preview_panel_names_to_confirm_modal(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->assertSeeHtml('employeeEditConfirm')
            ->assertSeeHtml('confirmEdit()')
            ->assertSeeHtml('corehr.tabs.personal')
            ->assertSeeHtml('corehr.tabs.edit-employment-step')
            ->assertSeeHtml('payroll.employee-compensation-panel')
            ->assertSeeHtml('corehr.tabs.bank');
    }

    public function test_collected_preview_shows_every_changed_field(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeEdit::class, ['employment' => $active])
            ->call('showCollectedEditPreview', [
                [
                    'field' => 'full_name',
                    'label' => 'Full name',
                    'old' => 'Old Name',
                    'new' => 'New Name',
                ],
                [
                    'field' => 'basic_salary',
                    'label' => 'Basic salary',
                    'old' => '45000.00',
                    'new' => '50000.00',
                ],
                [
                    'field' => 'account_no',
                    'label' => 'Account no.',
                    'old' => '0011111111',
                    'new' => '0022222222',
                ],
            ])
            ->assertSee('Full name')
            ->assertSee('Old Name')
            ->assertSee('New Name')
            ->assertSee('Basic salary')
            ->assertSee('45000.00')
            ->assertSee('50000.00')
            ->assertSee('Account no.')
            ->assertSee('0011111111')
            ->assertSee('0022222222')
            ->assertDontSee('Nothing was changed.');
    }

    public function test_related_update_preview_shows_old_and_new_text(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $contact = PersonEmergencyContact::factory()->create([
            'person_id' => $active->person_id,
            'name' => 'Old Contact',
            'relationship' => 'Wife',
            'phone' => '0711111111',
        ]);
        $this->loginAs('hr-manager', $a);

        Livewire::test(Personal::class, [
            'employment' => $active->fresh(),
            'deferRelatedSaves' => true,
            'profileSheet' => true,
        ])
            ->set('pendingChildren', [[
                'kind' => 'emergency',
                'id' => $contact->id,
                'payload' => [
                    'id' => $contact->id,
                    'name' => 'New Contact',
                    'relationship' => 'Wife',
                    'phone' => '0722222222',
                ],
            ]])
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Emergency contact'
                    && str_contains($row['old'], 'Old Contact')
                    && str_contains($row['new'], 'New Contact'));
            });
    }

    public function test_related_remove_preview_shows_old_name(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $contact = PersonEmergencyContact::factory()->create([
            'person_id' => $active->person_id,
            'name' => 'Remove Me',
            'relationship' => 'Wife',
            'phone' => '0733333333',
        ]);
        $this->loginAs('hr-manager', $a);

        Livewire::test(Personal::class, [
            'employment' => $active->fresh(),
            'deferRelatedSaves' => true,
            'profileSheet' => true,
        ])
            ->set('removedChildren', [[
                'kind' => 'emergency',
                'id' => $contact->id,
            ]])
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Emergency contact'
                    && str_contains($row['old'], 'Remove Me')
                    && $row['new'] === 'Remove');
            });
    }

    public function test_department_change_appears_as_its_own_row(): void
    {
        $a = $this->company();
        $active = $this->hired(c: $a);
        $current = $active->assignmentOn(now(config('app.timezone'))->toDateString());
        $oldDepartment = OrgUnit::query()->findOrFail($current?->org_unit_id);
        $newDepartment = OrgUnit::factory()->create([
            'company_id' => $a->id,
            'name' => 'New Department',
        ]);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EditEmploymentStep::class, [
            'employment' => $active->fresh(),
            'unifiedApprovalSave' => true,
            'profileSheet' => true,
        ])
            ->set('departmentId', $newDepartment->id)
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params) use ($oldDepartment): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Department'
                    && $row['old'] === $oldDepartment->name
                    && $row['new'] === 'New Department');
            });
    }

    public function test_unsaved_allowance_amount_appears_in_compensation_preview(): void
    {
        $a = $this->company();
        $active = $this->paid('2026-01-01', $a);
        $this->loginAs('hr-manager', $a);

        Livewire::test(EmployeeCompensationPanel::class, [
            'employment' => $active,
            'profileSheet' => true,
        ])
            ->set('component_code', 'FUEL')
            ->set('component_amount', '2500.00')
            ->call('collectEditPreview')
            ->assertDispatched('edit-preview-chunk', function (string $event, array $params): bool {
                $rows = collect($params['changes'] ?? []);

                return $rows->contains(fn (array $row): bool => $row['label'] === 'Fuel allowance'
                    && $row['old'] === '—'
                    && $row['new'] === '2500.00');
            });
    }

    public function test_resigned_employee_cannot_open_edit_page(): void
    {
        $a = $this->company();
        $exited = app(EmploymentService::class)->exit($this->hired('2026-01-01', $a), '2026-06-30', ExitReason::RESIGNATION);

        $this->loginAs('hr-officer', $a);

        $this->get(route('employees.edit', $exited))->assertForbidden();
    }
}
