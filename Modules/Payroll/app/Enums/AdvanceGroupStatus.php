<?php

namespace Modules\Payroll\Enums;

enum AdvanceGroupStatus: string
{
    case OPEN = 'OPEN';
    case APPROVED = 'APPROVED';
    case PAID = 'PAID';
    case CANCELLED = 'CANCELLED';
}
