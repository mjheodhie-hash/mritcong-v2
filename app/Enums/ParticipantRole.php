<?php

namespace App\Enums;

enum ParticipantRole: string
{
    case Unknown = 'unknown';
    case Student = 'student';
    case Faculty = 'faculty';
    case Professional = 'professional';
    case Other = 'other';
}
