<?php

namespace Modules\Payroll\Services;

use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Exceptions\PayGroupMissing;
use Modules\Payroll\Models\PayGroup;

final class PayGroupResolver
{
    /** @var array<string, string> */
    public const REGULATION_TO_PAY_GROUP = [
        'SHO' => 'SHOP_OFFICE',
        'OFF' => 'SHOP_OFFICE',
        'WBO' => 'WAGES_BOARD',
    ];

    /** @var array<int, StaffWorkCategory|null> */
    private array $staffCache = [];

    /** @var array<string, PayGroup|null> */
    private array $groupCache = [];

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
        $staffId = $employment->staff_work_category_id;
        if ($staffId === null) {
            return null;
        }

        if (! array_key_exists($staffId, $this->staffCache)) {
            $this->staffCache[$staffId] = StaffWorkCategory::query()->find($staffId);
        }
        $staff = $this->staffCache[$staffId];
        $payGroupCode = $staff !== null
            ? (self::REGULATION_TO_PAY_GROUP[$staff->code] ?? null)
            : null;
        if ($payGroupCode === null) {
            return null;
        }

        if (! array_key_exists($payGroupCode, $this->groupCache)) {
            $this->groupCache[$payGroupCode] = PayGroup::query()->where('code', $payGroupCode)->first();
        }

        return $this->groupCache[$payGroupCode];
    }
}
