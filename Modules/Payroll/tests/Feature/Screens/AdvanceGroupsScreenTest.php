<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\ApprovalDefinitionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Calendar\Services\PayPeriodService;
use Modules\Payroll\Enums\AdvanceGroupStatus;
use Modules\Payroll\Enums\AdvanceStatus;
use Modules\Payroll\Exports\AdvanceGroupSignatureExport;
use Modules\Payroll\Livewire\AdvanceGroupShow;
use Modules\Payroll\Livewire\AdvanceGroupsIndex;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryAdvanceGroup;
use Modules\Payroll\Services\AdvanceGroupService;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class AdvanceGroupsScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(ApprovalDefinitionSeeder::class);
        $this->travelTo('2026-12-15');
    }

    public function test_screen_needs_permission(): void
    {
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.advance-groups'))->assertForbidden();
    }

    public function test_create_group_from_index_and_manage_on_show(): void
    {
        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);

        Livewire::test(AdvanceGroupsIndex::class)
            ->call('openCreate')
            ->set('payPeriodId', (string) $period->id)
            ->set('scheduledDate', '2026-12-11')
            ->set('percentage', '50')
            ->call('save')
            ->assertHasNoErrors();

        $group = SalaryAdvanceGroup::query()->firstOrFail();
        $this->assertSame(AdvanceGroupStatus::OPEN, $group->status);
        $this->assertSame('2026-12 advance 2026-12-11', $group->name);
        $this->assertSame('202612-20261211', $group->code);

        Livewire::test(AdvanceGroupShow::class, ['group' => $group])
            ->set('selectedEmploymentIds', [$employment->id])
            ->call('addSelected')
            ->assertHasNoErrors()
            ->assertSee($employment->employee_no);

        $advance = SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail();
        $this->assertSame(AdvanceStatus::PENDING, $advance->status);

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->call('editAmount', $advance->id)
            ->assertSet('editingAdvanceId', $advance->id)
            ->assertSee('Save')
            ->set('editAmounts.'.$advance->id, '9000.00')
            ->call('saveAmount', $advance->id)
            ->assertHasNoErrors()
            ->assertSet('editingAdvanceId', null)
            ->call('requestApproval')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('Approved amounts filled from request amounts')
            ->assertSee('Approved amount')
            ->assertSee('Edit approval amount')
            ->call('editAmount', $advance->id)
            ->set('editAmounts.'.$advance->id, '8800.00')
            ->call('saveAmount', $advance->id)
            ->assertHasNoErrors()
            ->call('submitForApproval')
            ->assertHasNoErrors()
            ->assertRedirect(route('approvals.index'));

        $this->assertSame(AdvanceGroupStatus::PENDING_APPROVAL, $group->fresh()->status);
        $this->assertNotNull($group->fresh()->approval_request_id);

        app(AdvanceGroupService::class)->approve(
            $group->fresh(),
            $officer,
            $group->fresh()->approval_request_id,
        );

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->assertSee('All advance approval')
            ->set('paidOn', '2026-12-12')
            ->set('paymentReference', 'GRP-1')
            ->call('markPaid')
            ->assertHasNoErrors();

        $this->assertSame(AdvanceGroupStatus::PAID, $group->fresh()->status);
        $this->assertSame(AdvanceStatus::PAID, $advance->fresh()->status);
        $this->assertSame('8800.00', (string) $advance->fresh()->approved_amount);
        $this->assertSame('9000.00', (string) $advance->fresh()->amount);
    }

    public function test_request_approval_and_detail_pdf(): void
    {
        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $svc = app(AdvanceGroupService::class);
        $group = $svc->create($period, '2026-12-14', $officer, null, null);
        $svc->addEmployees($group, [$employment->id], $officer);
        $advance = SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail();
        $svc->updateAmount($advance, '5000.00', $officer);

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->call('requestApproval')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertSee('Approved amounts filled from request amounts');

        $this->assertSame(AdvanceGroupStatus::REVIEW, $group->fresh()->status);
        $this->assertNull($group->fresh()->approval_request_id);
        $this->assertSame('5000.00', (string) $advance->fresh()->approved_amount);

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->call('submitForApproval')
            ->assertHasNoErrors()
            ->assertRedirect(route('approvals.index'));

        $this->assertNotNull($group->fresh()->approval_request_id);
        $this->assertSame(AdvanceGroupStatus::PENDING_APPROVAL, $group->fresh()->status);

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->assertSee('Advance approval request')
            ->call('downloadDetailPdf')
            ->assertFileDownloaded('advance-group-'.$group->code.'.pdf');
    }

    public function test_signature_excel_download(): void
    {
        $employment = $this->paid();
        $company = $employment->company;
        $officer = $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $period = app(PayPeriodService::class)->ensure($company, 2026, 12);
        $svc = app(AdvanceGroupService::class);
        $group = $svc->create($period, '2026-12-13', $officer, null, null);
        $svc->addEmployees($group, [$employment->id], $officer);
        $advance = SalaryAdvance::query()->where('advance_group_id', $group->id)->firstOrFail();
        $svc->updateAmount($advance, '5000.00', $officer);

        Excel::fake();

        Livewire::test(AdvanceGroupShow::class, ['group' => $group->fresh()])
            ->call('downloadSignature');

        Excel::assertDownloaded('advance-group-signature-'.$group->code.'.xlsx', function (AdvanceGroupSignatureExport $export) {
            $rows = $export->array();

            return count($rows) === 1 && $rows[0][2] === '5000.00';
        });
    }
}
