<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Payroll\Enums\CalcMethod;

return new class extends Migration
{
    /** @var list<string> */
    private const CODES = [
        'FUEL',
        'MOBILE',
        'VEHICLE',
        'ACCOM',
        'SPECIAL',
        'TEMP_ALLOW',
        'INTERN_ALLOW',
    ];

    public function up(): void
    {
        DB::table('pay_components')
            ->whereIn('code', self::CODES)
            ->update(['method' => CalcMethod::PROPORTIONAL->value]);
    }

    public function down(): void
    {
        DB::table('pay_components')
            ->whereIn('code', self::CODES)
            ->update(['method' => CalcMethod::FIXED->value]);
    }
};
