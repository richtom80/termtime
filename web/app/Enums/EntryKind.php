<?php

namespace App\Enums;

enum EntryKind: string
{
    case Manual = 'manual';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
}
