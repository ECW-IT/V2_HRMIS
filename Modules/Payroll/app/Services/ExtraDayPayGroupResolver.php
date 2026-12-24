<?php

namespace Modules\Payroll\Services;

use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Models\PayGroup;

final class ExtraDayPayGroupResolver
{
    public const EXECUTIVE_MAX_LEVEL = 5;

    /** @var array<string, string> */
    public const REGULATION_TO_PAY_GROUP = [
        'SHO' => 'SHOP_OFFICE',
        'WBO' => 'WAGES_BOARD',
    ];

    public function tryResolve(Employment $employment): ?PayGroup
    {
        $categoryId = $employment->employee_category_id;
        if ($categoryId !== null) {
            $category = EmployeeCategory::query()->find($categoryId);
            if ($category !== null && $category->level <= self::EXECUTIVE_MAX_LEVEL) {
                return PayGroup::query()->where('code', 'EXECUTIVE')->first();
            }
        }

        $staffId = $employment->staff_work_category_id;
        if ($staffId === null) {
            return null;
        }

        $staff = StaffWorkCategory::query()->find($staffId);
        $payGroupCode = $staff !== null
            ? (self::REGULATION_TO_PAY_GROUP[$staff->code] ?? null)
            : null;
        if ($payGroupCode === null) {
            return null;
        }

        return PayGroup::query()->where('code', $payGroupCode)->first();
    }
}
