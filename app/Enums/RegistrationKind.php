<?php

namespace App\Enums;

enum RegistrationKind: string
{
    case Individual = 'individual';
    case Bulk = 'bulk';
}
