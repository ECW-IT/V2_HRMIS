<?php

namespace Modules\AccessControl\Support;

final class MainRoleCatalog
{
    public const DEVELOPMENT = 'DEVELOPMENT';

    public const CUSTOMER = 'CUSTOMER';

    /**
     * @return array<string, array{name: string, roles: list<string>}>
     */
    public static function definitions(): array
    {
        return [
            self::DEVELOPMENT => [
                'name' => 'Development',
                'roles' => ['super-admin', 'ceo', 'manager'],
            ],
            self::CUSTOMER => [
                'name' => 'Customer',
                'roles' => ['hr-manager', 'hr-officer', 'payroll-officer', 'auditor', 'line-manager'],
            ],
        ];
    }

    public static function label(string $roleName): string
    {
        return match ($roleName) {
            'super-admin' => 'Super admin',
            'ceo' => 'CEO',
            'manager' => 'Manager',
            'hr-manager' => 'HR Manager',
            'hr-officer' => 'HR Officer',
            'payroll-officer' => 'Payroll officer',
            'auditor' => 'Auditor',
            'line-manager' => 'Line manager',
            default => $roleName,
        };
    }
}
