<?php

namespace Modules\Leave\Enums;

enum LeavePortion: string
{
    case FULL = 'FULL';
    case MORNING = 'MORNING';
    case EVENING = 'EVENING';

    public function label(): string
    {
        return match ($this) {
            self::FULL => 'Full day',
            self::MORNING => 'Half day morning',
            self::EVENING => 'Half day evening',
        };
    }
}
