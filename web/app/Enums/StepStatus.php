<?php

namespace App\Enums;

enum StepStatus: string
{
    case Waiting = 'waiting';
    case Invited = 'invited';
    case Signed = 'signed';
    case Refused = 'refused';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Signed, self::Refused, self::Cancelled], true);
    }
}
