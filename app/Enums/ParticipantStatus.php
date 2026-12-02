<?php

namespace App\Enums;

enum ParticipantStatus: string
{
    case Active = 'active';
    case Withdrawn = 'withdrawn';
}
