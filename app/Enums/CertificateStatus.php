<?php

namespace App\Enums;

enum CertificateStatus: string
{
    case Pending = 'pending';
    case Generating = 'generating';
    case Failed = 'failed';
    case Issued = 'issued';
    case Revoked = 'revoked';
}
