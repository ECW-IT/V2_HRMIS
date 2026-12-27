<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('employee_compensations')
            ->where('ot_rate_mode', 'CALCULATED')
            ->whereNull('ot_rate')
            ->orderBy('id')
            ->get(['id', 'company_id', 'basic_salary', 'effective_from']);

        foreach ($rows as $row) {
            $from = substr((string) $row->effective_from, 0, 10);
            $settings = DB::table('company_pay_settings')
                ->where('company_id', $row->company_id)
                ->whereDate('effective_from', '<=', $from)
                ->where(function ($q) use ($from) {
                    $q->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $from);
                })
                ->orderByDesc('effective_from')
                ->first();

            if ($settings === null || (int) $settings->hours_per_month <= 0) {
                continue;
            }

            $product = bcmul((string) $row->basic_salary, (string) $settings->ot_multiplier, 6);
            $raw = bcdiv($product, (string) $settings->hours_per_month, 6);
            $rate = number_format(round((float) $raw, 2, PHP_ROUND_HALF_UP), 2, '.', '');

            DB::table('employee_compensations')
                ->where('id', $row->id)
                ->update(['ot_rate' => $rate]);
        }
    }

    public function down(): void
    {
        DB::table('employee_compensations')
            ->where('ot_rate_mode', 'CALCULATED')
            ->update(['ot_rate' => null]);
    }
};
