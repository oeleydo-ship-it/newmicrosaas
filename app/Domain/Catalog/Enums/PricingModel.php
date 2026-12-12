<?php

namespace App\Domain\Catalog\Enums;

enum PricingModel: string
{
    case Free = 'free';
    case Freemium = 'freemium';
    case Paid = 'paid';
    case Contact = 'contact';
    case Unknown = 'unknown';
}
