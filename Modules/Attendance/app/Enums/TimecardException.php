<?php

namespace Modules\Attendance\Enums;

enum TimecardException: string
{
    case MISSING_PUNCH = 'MISSING_PUNCH';
    case SHORT_PRESENCE = 'SHORT_PRESENCE';
    case NO_PROFILE = 'NO_PROFILE';

    public function label(): string
    {
        return match ($this) {
            self::MISSING_PUNCH, self::SHORT_PRESENCE => 'Incomplete',
            self::NO_PROFILE => 'No time profile',
        };
    }
}
