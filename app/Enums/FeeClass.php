<?php

namespace App\Enums;

enum FeeClass: string
{
    case Paid = 'paid';
    case Free = 'free';
}
