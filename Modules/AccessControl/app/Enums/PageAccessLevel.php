<?php

namespace Modules\AccessControl\Enums;

enum PageAccessLevel: string
{
    case NONE = 'NONE';
    case PARTIAL = 'PARTIAL';
    case FULL = 'FULL';
}
