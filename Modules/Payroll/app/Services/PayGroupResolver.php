<?php

namespace Modules\Payroll\Services;

use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Exceptions\PayGroupMissing;
use Modules\Payroll\Models\PayGroup;

final class PayGroupResolver
{
    public function resolve(Employment $employment, \DateTimeInterface|string $on): PayGroup
    {
        $group = $this->tryResolve($employment, $on);
        if ($group === null) {
            throw new PayGroupMissing('No pay group is set for this employee.');
        }

        return $group;
    }

    public function tryResolve(Employment $employment, \DateTimeInterface|string $on): ?PayGroup
    {
        $categoryId = $employment->employee_category_id;
        if ($categoryId !== null) {
            $category = EmployeeCategory::query()->find($categoryId);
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
