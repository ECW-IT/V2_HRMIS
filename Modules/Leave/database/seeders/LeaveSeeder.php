<?php

namespace Modules\Leave\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Leave\Models\LeavePolicy;
use Modules\Leave\Models\LeaveType;

class LeaveSeeder extends Seeder
{
    /** Leave types named by HR. Days per period for AL and CL are set on the Leave policies screen. */
    private const TYPES = [
        ['code' => 'AL', 'name' => 'Annual leave', 'counts_as_credited' => true, 'deducts_balance' => true],
        ['code' => 'CL', 'name' => 'Casual leave', 'counts_as_credited' => true, 'deducts_balance' => true],
        ['code' => 'MAT', 'name' => 'Maternity leave', 'counts_as_credited' => true, 'deducts_balance' => false],
        ['code' => 'MED', 'name' => 'Medical leave', 'counts_as_credited' => true, 'deducts_balance' => false],
        ['code' => 'DO', 'name' => 'Day off', 'counts_as_credited' => false, 'deducts_balance' => false],
        ['code' => 'COMP', 'name' => 'Company leave', 'counts_as_credited' => true, 'deducts_balance' => false],
    ];

    public function run(): void
    {
        // PLACEHOLDER values — assumptions A1 and A2 in 06_phase_2_plan.md. Confirm with HR.
        $type = LeaveType::query()->updateOrCreate(
            ['code' => 'ML'],
            [
                'name' => 'Monthly Leave',
                'counts_as_credited' => false,
                'allows_half_day' => true,
                'enforce_balance' => true,
                'requires_document' => false,
                'is_active' => true,
            ],
        );

        LeavePolicy::query()->updateOrCreate(
            [
                'leave_type_id' => $type->id,
                'company_id' => null,
                'employee_category_id' => null,
                'employment_type' => null,
                'effective_from' => '2026-01-01',
            ],
            [
                'days_per_period' => 8.0,
                'effective_to' => null,
            ],
        );

        foreach (self::TYPES as $row) {
            LeaveType::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'counts_as_credited' => $row['counts_as_credited'],
                    'deducts_balance' => $row['deducts_balance'],
                    'allows_half_day' => true,
                    'enforce_balance' => false,
                    'requires_document' => false,
                    'is_active' => true,
                ],
            );
        }
    }
}
