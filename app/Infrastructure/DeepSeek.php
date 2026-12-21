<?php

namespace App\Infrastructure;

/** What differs when the configured OpenAI-compatible service is DeepSeek (V4 and later; api-docs.deepseek.com). */
final class DeepSeek
{
    public static function isHost(?string $baseUrl): bool
    {
        $host = strtolower((string) parse_url(trim((string) $baseUrl), PHP_URL_HOST));

        return $host === 'deepseek.com' || str_ends_with($host, '.deepseek.com');
    }

    /**
     * V4 models think by default, which would use up our short output limits before the answer starts. We ask for
     * structured data, so thinking is switched off. Other services do not know this field and never receive it.
     *
     * @return array<string, mixed>
     */
    public static function options(?string $baseUrl): array
    {
        return self::isHost($baseUrl) ? ['thinking' => ['type' => 'disabled']] : [];
    }
}
