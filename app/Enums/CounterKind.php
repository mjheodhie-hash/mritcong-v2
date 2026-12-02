<?php

namespace App\Enums;

enum CounterKind: string
{
    case Individual = 'individual';
    case Bulk = 'bulk';
    case Competition = 'competition';
}
