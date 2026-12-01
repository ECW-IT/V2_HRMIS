<?php

namespace Modules\Leave\Tests\Feature\Screens;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Livewire\LeavePoliciesIndex;
use Modules\Leave\Models\LeavePolicy;
use Modules\Leave\Models\LeaveType;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeavePoliciesScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->seed(LeaveSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_policies_screen_uses_time_and_leave_module_layout(): void
    {
        $company = $this->company();
        $this->loginAs('hr-officer', $company);

        $this->get(route('leave.policies.index'))
            ->assertOk()
            ->assertSee('Time & Leave')
            ->assertSee('Leave policies')
            ->assertSee('Leave types');
    }

    public function test_create_edit_and_end_policy(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        $type = LeaveType::query()->where('code', 'ML')->firstOrFail();

        Livewire::test(LeavePoliciesIndex::class)
            ->call('openCreate')
            ->set('leaveTypeId', $type->id)
            ->set('companyId', $company->id)
            ->set('employmentType', EmploymentType::PERMANENT->value)
            ->set('daysPerPeriod', '10.0')
            ->set('effectiveFrom', '2026-12-01')
            ->call('save')
            ->assertHasNoErrors();

        $policy = LeavePolicy::query()
            ->where('leave_type_id', $type->id)
            ->where('company_id', $company->id)
            ->where('days_per_period', '10.0')
            ->firstOrFail();

        Livewire::test(LeavePoliciesIndex::class)
            ->call('edit', $policy->id)
            ->set('daysPerPeriod', '12.0')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('12.0', (string) $policy->fresh()->days_per_period);

        Livewire::test(LeavePoliciesIndex::class)
            ->call('end', $policy->id);

        $this->assertNotNull($policy->fresh()->effective_to);
    }
}
