<?php

namespace App\Domain\Catalog\Enums;

enum ProductType: string
{
    case Saas = 'saas';
    case App = 'app';
    case Website = 'website';
    case AiTool = 'ai_tool';
    case Plugin = 'plugin';
    case Other = 'other';
}
