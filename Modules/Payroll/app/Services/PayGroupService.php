<?php

namespace Modules\Payroll\Services;

use Illuminate\Support\Facades\Gate;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Payroll\Exceptions\InvalidPayRule;
use Modules\Payroll\Models\PayGroup;

final class PayGroupService
{
    public function create(string $code, string $name): PayGroup
    {
        Gate::authorize('payroll.config');

        $code = strtoupper(trim($code));
        $name = trim($name);

        if ($code === '' || $name === '') {
            throw new InvalidPayRule('Enter a code and a name.');
        }

        if (PayGroup::query()->where('code', $code)->exists()) {
            throw new InvalidPayRule('That pay group code is already in use.');
        }

        return PayGroup::query()->create([
            'code' => $code,
            'name' => $name,
            'is_active' => true,
        ]);
    }

    public function update(PayGroup $group, string $name): PayGroup
    {
        Gate::authorize('payroll.config');

        $name = trim($name);
        if ($name === '') {
            throw new InvalidPayRule('Enter a name.');
        }

        $group->update(['name' => $name]);

        return $group->fresh();
    }

    public function deactivate(PayGroup $group): PayGroup
    {
        Gate::authorize('payroll.config');

        if (EmployeeCategory::query()->where('pay_group_id', $group->id)->exists()
            || Employment::query()->where('pay_group_id', $group->id)->exists()) {
            throw new InvalidPayRule('Cannot deactivate. This pay group is still assigned.');
        }

        $group->update(['is_active' => false]);

        return $group->fresh();
    }
}
