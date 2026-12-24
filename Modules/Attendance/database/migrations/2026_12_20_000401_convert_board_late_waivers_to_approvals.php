<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $logs = DB::table('timecard_decision_logs')
            ->where('kind', 'LATE_WAIVED')
            ->where('reason', 'Approved from daily board')
            ->orderBy('id')
            ->get(['id', 'timecard_id', 'user_id', 'created_at']);

        foreach ($logs as $log) {
            $latest = DB::table('timecard_decision_logs')
                ->where('timecard_id', $log->timecard_id)
                ->orderByDesc('id')
                ->first(['id', 'kind', 'reason']);

            if ($latest === null || (int) $latest->id !== (int) $log->id) {
                continue;
            }

            $card = DB::table('timecards')->where('id', $log->timecard_id)->first();
            if ($card === null || ! $card->late_waived) {
                continue;
            }

            DB::table('timecards')->where('id', $card->id)->update([
                'late_approved_minutes' => (int) $card->late_in_minutes + (int) $card->early_out_minutes,
                'late_decided_by' => $log->user_id,
                'late_decided_at' => $log->created_at,
                'late_waived' => false,
            ]);
        }
    }

    public function down(): void
    {
        $logs = DB::table('timecard_decision_logs')
            ->where('kind', 'LATE_WAIVED')
            ->where('reason', 'Approved from daily board')
            ->orderBy('id')
            ->get(['id', 'timecard_id']);

        foreach ($logs as $log) {
            $latest = DB::table('timecard_decision_logs')
                ->where('timecard_id', $log->timecard_id)
                ->orderByDesc('id')
                ->first(['id']);

            if ($latest === null || (int) $latest->id !== (int) $log->id) {
                continue;
            }

            DB::table('timecards')->where('id', $log->timecard_id)->update([
                'late_approved_minutes' => null,
                'late_decided_by' => null,
                'late_decided_at' => null,
                'late_waived' => true,
            ]);
        }
    }
};
