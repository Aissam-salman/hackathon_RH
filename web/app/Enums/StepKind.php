<?php

namespace App\Enums;

/** A validation is not automatically a signature: each step's kind must be confirmed (CDC 6.1). */
enum StepKind: string
{
    case Signature = 'signature';
    case Approval = 'approval';
}
