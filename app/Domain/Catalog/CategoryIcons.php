<?php

namespace App\Domain\Catalog;

/**
 * Whitelist of lucide icon names an admin may assign to a category. The same names are mapped to components in
 * resources/js/lib/categoryIcons.ts - keep both lists in sync.
 */
final class CategoryIcons
{
    public const ALL = [
        'folder', 'bot', 'pen-tool', 'image', 'video', 'music', 'code', 'terminal', 'bar-chart-3', 'line-chart',
        'megaphone', 'shopping-cart', 'briefcase', 'graduation-cap', 'headphones', 'message-square', 'mail', 'calendar',
        'database', 'shield', 'cpu', 'globe', 'languages', 'book-open', 'palette', 'camera', 'mic', 'file-text',
        'users', 'zap', 'sparkles', 'wrench', 'heart-pulse', 'banknote', 'scale', 'plane',
    ];
}
