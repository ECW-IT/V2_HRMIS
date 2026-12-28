<?php

namespace Modules\Payroll\Services;

use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Models\PayGroup;

final class ExtraDayPayGroupResolver
{
    public const EXECUTIVE_MAX_LEVEL = 5;

    public function tryResolve(Employment $employment): ?PayGroup
    {
        $categoryId = $employment->employee_category_id;
        if ($categoryId !== null) {
            $category = EmployeeCategory::query()->find($categoryId);
            if ($category !== null && $category->level <= self::EXECUTIVE_MAX_LEVEL) {
                return PayGroup::query()->where('code', 'EXECUTIVE')->first();
            }

            if ($category !== null && $category->pay_group_id !== null) {
                return PayGroup::query()->find($category->pay_group_id);
            }
        }

        if ($employment->pay_group_id !== null) {
            return PayGroup::query()->find($employment->pay_group_id);
        }

        return null;
    }
}
