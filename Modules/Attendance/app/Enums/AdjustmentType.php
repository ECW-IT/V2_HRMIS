<?php

namespace Modules\Attendance\Enums;

enum AdjustmentType: string
{
    case ADD_PUNCH = 'ADD_PUNCH';
    case VOID_PUNCH = 'VOID_PUNCH';
    case CHANGE_PUNCH = 'CHANGE_PUNCH';
    case MOVE_PUNCH = 'MOVE_PUNCH';
    case UNDO_MOVE = 'UNDO_MOVE';
}
