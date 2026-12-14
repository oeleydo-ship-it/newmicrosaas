<?php

namespace App\Domain\Owner\Enums;

enum ClaimMethod: string
{
    case DnsTxt = 'dns_txt';
    case File = 'file';
    case DomainEmail = 'domain_email';
}
