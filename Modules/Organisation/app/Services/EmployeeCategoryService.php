<?php

namespace Modules\Organisation\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Services\TimecardService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\Calendar\Enums\PeriodStatus;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Exceptions\CannotDeactivate;
use Modules\Organisation\Exceptions\DuplicateName;
use Modules\Organisation\Exceptions\InvalidCategoryBreak;
use Modules\Organisation\Models\EmployeeCategory;

final class EmployeeCategoryService
{
    /** @param  array{code: string, name: string, level: int}  $data */
    public function create(array $data): EmployeeCategory
    {
        $nameKey = self::nameKey($data['name']);
        $this->assertUniqueNameKey($nameKey);
        $level = (int) $data['level'];

        return DB::transaction(function () use ($data, $nameKey, $level) {
            $this->makeRoomForLevel($level);

            $category = EmployeeCategory::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'name_key' => $nameKey,
                'level' => $level,
                'is_active' => true,
                'early_ot' => (bool) ($data['early_ot'] ?? false),
                'evening_ot' => (bool) ($data['evening_ot'] ?? false),
                'late_deduction' => (bool) ($data['late_deduction'] ?? false),
                'evening_late' => (bool) ($data['evening_late'] ?? true),
                'pay_group_id' => $data['pay_group_id'] ?? null,
            ]);

            if (array_key_exists('breaks', $data)) {
                $this->replaceBreaks($category, $data['breaks']);
            }

            return $category->fresh('breaks');
        });
    }

    /** @param  array{code?: string, name?: string, level?: int, is_active?: bool}  $data */
    public function update(EmployeeCategory $category, array $data): EmployeeCategory
    {
        $name = $data['name'] ?? $category->name;
        $nameKey = self::nameKey($name);

        if ($nameKey !== $category->name_key) {
            $this->assertUniqueNameKey($nameKey, $category->id);
        }

        $level = array_key_exists('level', $data) ? (int) $data['level'] : $category->level;

        $before = [
            'early_ot' => (bool) $category->early_ot,
            'evening_ot' => (bool) $category->evening_ot,
            'late_deduction' => (bool) $category->late_deduction,
            'evening_late' => (bool) $category->evening_late,
        ];
        $breaksBefore = $category->breaks()->orderBy('id')->get(['name', 'start_time', 'end_time', 'is_paid'])->toArray();

        $updated = DB::transaction(function () use ($category, $data, $name, $nameKey, $level) {
            if ($level !== $category->level) {
                $this->moveLevel($category, $level);
            }

            $category->update([
                'code' => $data['code'] ?? $category->code,
                'name' => $name,
                'name_key' => $nameKey,
                'level' => $level,
                'is_active' => $data['is_active'] ?? $category->is_active,
                'early_ot' => array_key_exists('early_ot', $data) ? (bool) $data['early_ot'] : $category->early_ot,
                'evening_ot' => array_key_exists('evening_ot', $data) ? (bool) $data['evening_ot'] : $category->evening_ot,
                'late_deduction' => array_key_exists('late_deduction', $data) ? (bool) $data['late_deduction'] : $category->late_deduction,
                'evening_late' => array_key_exists('evening_late', $data) ? (bool) $data['evening_late'] : $category->evening_late,
                'pay_group_id' => array_key_exists('pay_group_id', $data) ? $data['pay_group_id'] : $category->pay_group_id,
            ]);

            if (array_key_exists('breaks', $data)) {
                $this->replaceBreaks($category, $data['breaks']);
            }

            return $category->fresh('breaks');
        });

        $breaksAfter = $updated->breaks()->orderBy('id')->get(['name', 'start_time', 'end_time', 'is_paid'])->toArray();
        $timeChanged = $before['early_ot'] !== (bool) $updated->early_ot
            || $before['evening_ot'] !== (bool) $updated->evening_ot
            || $before['late_deduction'] !== (bool) $updated->late_deduction
            || $before['evening_late'] !== (bool) $updated->evening_late
            || $breaksBefore !== $breaksAfter;

        if ($timeChanged) {
            $this->recomputeInheritAttendance($updated);
        }

        return $updated;
    }

    private function recomputeInheritAttendance(EmployeeCategory $category): void
    {
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $profiles = app(TimeProfileService::class);
        $timecards = app(TimecardService::class);

        $employments = Employment::query()
            ->where('employee_category_id', $category->id)
            ->get();

        foreach ($employments as $employment) {
            $profile = $profiles->on($employment, $today);
            if ($profile === null) {
                continue;
            }

            $inherits = $profile->ot_mode === null
                || $profile->late_deduction === null
                || $profile->evening_late === null
                || $profile->break_available === null;
            if (! $inherits) {
                continue;
            }

            $from = PayPeriod::withoutGlobalScopes()
                ->where('company_id', $employment->company_id)
                ->where('status', PeriodStatus::OPEN)
                ->orderBy('start_date')
                ->value('start_date');
            $fromDate = $from !== null
                ? Carbon::parse($from)->toDateString()
                : Carbon::parse($today)->startOfMonth()->toDateString();
            if ($fromDate < $employment->hire_date->toDateString()) {
                $fromDate = $employment->hire_date->toDateString();
            }

            $timecards->computeRange((int) $employment->company_id, $fromDate, $today, [$employment->id]);
        }
    }

    /** @param  list<array{name?: string, start_time?: string, end_time?: string, is_paid?: bool}>  $breaks */
    private function replaceBreaks(EmployeeCategory $category, array $breaks): void
    {
        $category->breaks()->delete();

        foreach ($breaks as $break) {
            $name = trim((string) ($break['name'] ?? ''));
            $start = $this->asTime((string) ($break['start_time'] ?? ''));
            $end = $this->asTime((string) ($break['end_time'] ?? ''));

            if ($name === '' || $start === '' || $end === '') {
                throw new InvalidCategoryBreak('Each break needs a name, start, and end.');
            }

            if ($start >= $end) {
                throw new InvalidCategoryBreak('A break must end after it starts.');
            }

            $category->breaks()->create([
                'name' => $name,
                'start_time' => $start,
                'end_time' => $end,
                'is_paid' => (bool) ($break['is_paid'] ?? false),
            ]);
        }
    }

    private function asTime(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{2}:\d{2}$/', $value) === 1) {
            return $value.':00';
        }

        return $value;
    }

    public function deactivate(EmployeeCategory $category): void
    {
        $hasActiveEmployees = Employment::query()
            ->where('employee_category_id', $category->id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->exists();

        if ($hasActiveEmployees) {
            throw new CannotDeactivate('Cannot deactivate. Active employees are still assigned to this category.');
        }

        $category->update(['is_active' => false]);
    }

    public static function nameKey(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name)) ?? '';

        return mb_strtolower($collapsed);
    }

    private function assertUniqueNameKey(string $nameKey, ?int $ignoreId = null): void
    {
        $exists = EmployeeCategory::query()
            ->where('name_key', $nameKey)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw new DuplicateName('An employee category with this name already exists.');
        }
    }

    /** Open a slot at $level by bumping that level and every higher one by one. */
    private function makeRoomForLevel(int $level): void
    {
        $occupied = EmployeeCategory::query()->where('level', $level)->exists();
        if (! $occupied) {
            return;
        }

        $ids = EmployeeCategory::query()
            ->where('level', '>=', $level)
            ->orderByDesc('level')
            ->pluck('id', 'level');

        foreach ($ids as $currentLevel => $id) {
            EmployeeCategory::query()->whereKey($id)->update(['level' => (int) $currentLevel + 1]);
        }
    }

    /** Move $category to $newLevel, shifting neighbours so levels stay unique. */
    private function moveLevel(EmployeeCategory $category, int $newLevel): void
    {
        $oldLevel = (int) $category->level;
        if ($newLevel === $oldLevel) {
            return;
        }

        $targetTaken = EmployeeCategory::query()
            ->where('level', $newLevel)
            ->whereKeyNot($category->id)
            ->exists();

        if (! $targetTaken) {
            $category->update(['level' => $newLevel]);

            return;
        }

        // Park on a free high level so the unique index stays happy while we shift.
        $tempLevel = max(
            (int) EmployeeCategory::query()->max('level') + 1,
            $oldLevel + 1,
            $newLevel + 1,
        );
        $category->update(['level' => $tempLevel]);

        if ($newLevel < $oldLevel) {
            // Moving up: bump [newLevel, oldLevel) one step higher.
            $rows = EmployeeCategory::query()
                ->where('level', '>=', $newLevel)
                ->where('level', '<', $oldLevel)
                ->orderByDesc('level')
                ->get(['id', 'level']);

            foreach ($rows as $row) {
                EmployeeCategory::query()->whereKey($row->id)->update(['level' => (int) $row->level + 1]);
            }
        } else {
            // Moving down: pull (oldLevel, newLevel] one step lower.
            $rows = EmployeeCategory::query()
                ->where('level', '>', $oldLevel)
                ->where('level', '<=', $newLevel)
                ->orderBy('level')
                ->get(['id', 'level']);

            foreach ($rows as $row) {
                EmployeeCategory::query()->whereKey($row->id)->update(['level' => (int) $row->level - 1]);
            }
        }

        $category->update(['level' => $newLevel]);
    }
}
