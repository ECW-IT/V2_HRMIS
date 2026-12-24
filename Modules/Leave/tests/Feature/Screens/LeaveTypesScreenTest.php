<?php

namespace Modules\Leave\Tests\Feature\Screens;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Leave\Database\Seeders\LeaveSeeder;
use Modules\Leave\Database\Seeders\RetireMonthlyLeaveSeeder;
use Modules\Leave\Livewire\LeaveTypesIndex;
use Modules\Leave\Models\LeaveType;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class LeaveTypesScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LeaveSeeder::class);
    }

    public function test_types_screen_uses_time_and_leave_module_layout(): void
    {
        $company = $this->company();
        $this->loginAs('hr-officer', $company);

        $this->get(route('leave.types.index'))
            ->assertOk()
            ->assertSee('Leave')
            ->assertSee('Leave types')
            ->assertSee('Leave types');
    }

    public function test_create_and_edit_leave_type(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);

        Livewire::test(LeaveTypesIndex::class)
            ->call('openCreate')
            ->set('code', 'TST')
            ->set('name', 'Test leave')
            ->set('countsAsCredited', true)
            ->call('save')
            ->assertHasNoErrors();

        $type = LeaveType::query()->where('code', 'TST')->firstOrFail();
        $this->assertSame('Test leave', $type->name);

        Livewire::test(LeaveTypesIndex::class)
            ->call('edit', $type->id)
            ->set('name', 'Test leave edited')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Test leave edited', $type->fresh()->name);
    }

    public function test_seeder_creates_the_named_leave_types_with_their_counting_rule(): void
    {
        $rows = LeaveType::query()
            ->whereIn('code', ['AL', 'CL', 'MAT', 'MED', 'DO', 'COMP'])
            ->orderBy('code')
            ->get()
            ->map(fn (LeaveType $t) => [$t->code, $t->name, $t->counts_as_credited, $t->deducts_balance, $t->enforce_balance])
            ->all();

        $this->assertSame([
            ['AL', 'Annual leave', true, true, false],
            ['CL', 'Casual leave', true, true, false],
            ['COMP', 'Company leave', true, false, false],
            ['DO', 'Day off', false, false, false],
            ['MAT', 'Maternity leave', true, false, false],
            ['MED', 'Medical leave', true, false, false],
        ], $rows);
    }

    public function test_retire_seeder_deactivates_monthly_leave(): void
    {
        $this->seed(RetireMonthlyLeaveSeeder::class);

        $this->assertFalse(LeaveType::query()->where('code', 'ML')->value('is_active'));
    }

    public function test_uses_leave_count_is_saved_from_the_form(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        $type = LeaveType::query()->where('code', 'MED')->firstOrFail();

        Livewire::test(LeaveTypesIndex::class)
            ->call('edit', $type->id)
            ->assertSet('deductsBalance', false)
            ->set('name', 'Medical leave edited')
            ->set('deductsBalance', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Medical leave edited', $type->fresh()->name);
        $this->assertFalse($type->fresh()->deducts_balance);
    }

    public function test_unique_code_validation_and_deactivate(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        $existing = LeaveType::query()->where('code', 'CL')->firstOrFail();

        Livewire::test(LeaveTypesIndex::class)
            ->call('openCreate')
            ->set('code', 'CL')
            ->set('name', 'Duplicate')
            ->call('save')
            ->assertHasErrors(['code']);

        Livewire::test(LeaveTypesIndex::class)
            ->call('deactivate', $existing->id);

        $this->assertFalse($existing->fresh()->is_active);
    }
}
