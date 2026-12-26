<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $profiles = DB::table('employment_time_profiles as p')
            ->join('employments as e', 'e.id', '=', 'p.employment_id')
            ->leftJoin('employee_categories as c', 'c.id', '=', 'e.employee_category_id')
            ->select([
                'p.id',
                'p.shift_id',
                'p.ot_mode',
                'p.late_deduction',
                'p.evening_late',
                'p.break_available',
                'c.early_ot',
                'c.evening_ot',
                'c.late_deduction as category_late',
                'c.evening_late as category_early',
                'c.id as category_id',
            ])
            ->get();

        foreach ($profiles as $profile) {
            $updates = [];
            $categoryOt = $this->categoryOtMode($profile->early_ot, $profile->evening_ot, $profile->category_id !== null);

            if ($profile->ot_mode !== null && strtoupper((string) $profile->ot_mode) === $categoryOt) {
                $updates['ot_mode'] = null;
            }

            $categoryLate = $profile->category_id === null ? 0 : (int) $profile->category_late;
            if ($profile->late_deduction !== null && (int) $profile->late_deduction === $categoryLate) {
                $updates['late_deduction'] = null;
            }

            $categoryEarly = $profile->category_id === null ? 1 : (int) $profile->category_early;
            if ($profile->evening_late !== null && (int) $profile->evening_late === $categoryEarly) {
                $updates['evening_late'] = null;
            }

            if ($profile->break_available !== null) {
                $categoryBreaks = $profile->category_id === null
                    ? 0
                    : DB::table('employee_category_breaks')->where('employee_category_id', $profile->category_id)->count();
                $shiftBreaks = DB::table('shift_breaks')->where('shift_id', $profile->shift_id)->count();
                $inheritBreak = ($categoryBreaks > 0 || ($categoryBreaks === 0 && $shiftBreaks > 0)) ? 1 : 0;
                if ((int) $profile->break_available === $inheritBreak) {
                    $updates['break_available'] = null;
                }
            }

            if ($updates !== []) {
                DB::table('employment_time_profiles')->where('id', $profile->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Inherit markers stay null; copied Yes/No values are not restored.
    }

    private function categoryOtMode(mixed $earlyOt, mixed $eveningOt, bool $hasCategory): string
    {
        if (! $hasCategory) {
            return 'NONE';
        }

        $early = (int) $earlyOt === 1;
        $evening = (int) $eveningOt === 1;

        return match (true) {
            $early && $evening => 'BOTH',
            $early => 'MORNING',
            $evening => 'EVENING',
            default => 'NONE',
        };
    }
};
