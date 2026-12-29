<?php

namespace Modules\CoreHr\Enums;

enum EmploymentType: string
{
    case PERMANENT = 'PERMANENT';
    case PROBATION = 'PROBATION';
    case INTERN = 'INTERN';
    case CONTRACT = 'CONTRACT';

    /**
     * Types offered when hiring. CONTRACT stays on the enum for existing employees.
     *
     * @return list<self>
     */
    public static function hireOptions(): array
    {
        return [self::PERMANENT, self::PROBATION, self::INTERN];
    }
}
