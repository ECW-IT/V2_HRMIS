<?php

namespace Modules\Leave\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Leave\Models\LeaveType;

class RetireMonthlyLeaveSeeder extends Seeder
{
    /** Monthly leave is replaced by the named leave types. Existing requests keep pointing at it. */
    public function run(): void
    {
        LeaveType::query()->where('code', 'ML')->update(['is_active' => false]);
    }
}
