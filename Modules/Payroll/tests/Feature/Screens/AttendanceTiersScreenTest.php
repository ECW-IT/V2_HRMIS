<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Payroll\Livewire\AttendanceTiersIndex;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class AttendanceTiersScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    public function test_screen_needs_its_permission_and_saves_a_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.attendance-tiers'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $from = now()->addMonth()->startOfMonth()->toDateString();

        Livewire::test(AttendanceTiersIndex::class)
            ->call('openCreate')
            ->set('code', 'FULL')
            ->set('name', 'Full attendance')
            ->set('base_amount', '5000.00')
            ->set('per_day_rate', '250.00')
            ->set('effective_from', $from)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('FULL')
            ->assertSee('Full attendance');

        $this->assertTrue(AttendanceAllowanceTier::query()->where('code', 'FULL')->exists());
    }

    public function test_officer_can_edit_an_existing_tier_in_place(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $tier = AttendanceAllowanceTier::query()->create([
            'code' => 'T1',
            'name' => 'Tier 1',
            'base_amount' => '5000.00',
            'per_day_rate' => '1000.00',
            'deduct_per_absent_day' => '0.00',
            'max_absent_days' => '3.00',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        Livewire::test(AttendanceTiersIndex::class)
            ->call('openEdit', $tier->id)
            ->assertSet('editingId', $tier->id)
            ->assertSet('showForm', true)
            ->set('name', 'Stage 01')
            ->set('base_amount', '5000.00')
            ->set('per_day_rate', '500.00')
            ->set('max_absent_days', '3.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSet('editingId', null)
            ->assertSee('Stage 01');

        $this->assertSame(1, AttendanceAllowanceTier::query()->where('code', 'T1')->count());
        $tier->refresh();
        $this->assertSame('Stage 01', $tier->name);
        $this->assertSame('5000.00', (string) $tier->base_amount);
        $this->assertSame('500.00', (string) $tier->per_day_rate);
        $this->assertSame('500.00', (string) $tier->deduct_per_absent_day);
        $this->assertSame('3.00', (string) $tier->max_absent_days);
    }
}
