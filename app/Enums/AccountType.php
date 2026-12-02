<?php

namespace App\Enums;

enum AccountType: string
{
    case SuperAdmin = 'super_admin';
    case Committee = 'committee';
}
