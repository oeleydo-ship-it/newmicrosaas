<?php

namespace App\Domain\Catalog\Enums;

enum PricingModel: string
{
    case Free = 'free';
    case Freemium = 'freemium';
    case Paid = 'paid';
    case LifetimeDeal = 'lifetime_deal';
    case Contact = 'contact';
    case Unknown = 'unknown';
}
