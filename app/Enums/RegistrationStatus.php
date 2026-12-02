<?php

namespace App\Enums;

enum RegistrationStatus: string
{
    case Pending = 'pending';
    case OnHold = 'on_hold';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
