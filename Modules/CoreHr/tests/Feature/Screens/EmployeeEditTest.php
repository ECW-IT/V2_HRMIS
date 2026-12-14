<?php

namespace Modules\CoreHr\Tests\Feature\Screens;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Enums\ExitReason;
use Modules\CoreHr\Livewire\EmployeeEdit;
use Modules\CoreHr\Services\EmploymentService;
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
            ->assertSee('Effective date')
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

    public function test_resigned_employee_cannot_open_edit_page(): void
    {
        $a = $this->company();
        $exited = app(EmploymentService::class)->exit($this->hired('2026-01-01', $a), '2026-06-30', ExitReason::RESIGNATION);

        $this->loginAs('hr-officer', $a);

        $this->get(route('employees.edit', $exited))->assertForbidden();
    }
}
