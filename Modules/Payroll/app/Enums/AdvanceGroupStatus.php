<?php

namespace Modules\Payroll\Enums;

enum AdvanceGroupStatus: string
{
    case OPEN = 'OPEN';
    case PENDING_APPROVAL = 'PENDING_APPROVAL';
    case REVIEW = 'REVIEW';
    case APPROVED = 'APPROVED';
    case PAID = 'PAID';
    case CANCELLED = 'CANCELLED';
}
