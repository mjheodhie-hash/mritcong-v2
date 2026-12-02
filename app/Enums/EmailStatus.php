<?php

namespace App\Enums;

enum EmailStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case RetryWait = 'retry_wait';
    case Accepted = 'accepted';
    case Delivered = 'delivered';
    case Bounced = 'bounced';
    case Failed = 'failed';
    case Uncertain = 'uncertain';
    case Cancelled = 'cancelled';
}
