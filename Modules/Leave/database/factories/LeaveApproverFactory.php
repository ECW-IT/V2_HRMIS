<?php

namespace Modules\Leave\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Enums\LeaveApproverStatus;
use Modules\Leave\Models\LeaveApprover;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;

/**
 * @extends Factory<LeaveApprover>
 */
class LeaveApproverFactory extends Factory
{
    protected $model = LeaveApprover::class;

    public function definition(): array
    {
        $employment = Employment::factory()->create();
        $approver = Employment::factory()->create(['company_id' => $employment->company_id]);
        $section = OrgUnit::factory()->create([
            'company_id' => $employment->company_id,
            'type' => OrgUnitType::SECTION,
        ]);

        return [
            'company_id' => $employment->company_id,
            'employment_id' => null,
            'org_unit_id' => $section->id,
            'approver_employment_id' => $approver->id,
            'location_id' => null,
            'status' => LeaveApproverStatus::ACTIVE,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'changed_by' => null,
        ];
    }
}
