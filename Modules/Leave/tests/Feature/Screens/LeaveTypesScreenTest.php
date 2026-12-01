<?php

namespace Modules\Leave\Tests\Feature\Screens;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Leave\Database\Seeders\LeaveSeeder;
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
            ->assertSee('Time & Leave')
            ->assertSee('Leave types')
            ->assertSee('Leave policies');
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

    public function test_unique_code_validation_and_deactivate(): void
    {
        $company = $this->company();
        $this->loginAs('hr-manager', $company);
        $existing = LeaveType::query()->where('code', 'ML')->firstOrFail();

        Livewire::test(LeaveTypesIndex::class)
            ->call('openCreate')
            ->set('code', 'ML')
            ->set('name', 'Duplicate')
            ->call('save')
            ->assertHasErrors(['code']);

        Livewire::test(LeaveTypesIndex::class)
            ->call('deactivate', $existing->id);

        $this->assertFalse($existing->fresh()->is_active);
    }
}
