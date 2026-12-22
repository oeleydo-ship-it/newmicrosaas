<?php

namespace App\Domain\Indexing\Services;

use App\Domain\Admin\Services\Settings;
use App\Domain\Indexing\Models\SearchSubmission;

/** The search engine settings, kept in platform_settings (the key and the Google credentials encrypted). */
class IndexingSettings
{
    public const SWITCHES = ['enabled', 'indexnow_enabled', 'google_enabled', 'blog', 'products', 'forum'];

    public function __construct(private readonly Settings $settings) {}

    /** Off until a Super Admin turns it on; the three content types are included by default. */
    public function on(string $switch): bool
    {
        return (bool) $this->settings->get('indexing_'.$switch, in_array($switch, ['blog', 'products', 'forum'], true));
    }

    public function set(string $switch, bool $on): void
    {
        $this->settings->set('indexing_'.$switch, $on);
    }

    public static function externalAllowed(): bool
    {
        $host = self::host();

        return config('indexing.external') && $host !== 'localhost' && str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === false;
    }

    public static function host(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /** Built from APP_URL, not from the request, so that every URL sent belongs to the one real address of the site. */
    public static function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    public static function sitemapUrl(): string
    {
        return self::absolute('/sitemap.xml');
    }

    /** Switched on and set up. */
    public function engineReady(string $engine): bool
    {
        return match ($engine) {
            SearchSubmission::INDEXNOW => $this->on('indexnow_enabled') && $this->indexNowKey() !== null,
            SearchSubmission::GOOGLE => $this->on('google_enabled') && $this->googleCredentials() !== null && $this->googleProperty() !== null,
        };
    }

    /** Pages of this type are announced by themselves. */
    public function automatic(string $type): bool
    {
        return $this->on('enabled') && $this->on($type) && $this->reachable($type);
    }

    /** With the forum switched off its pages answer 404. */
    public function reachable(string $type): bool
    {
        return $type !== 'forum' || filter_var($this->settings->get('forum_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function indexNowKey(): ?string
    {
        $key = $this->settings->get('indexing_indexnow_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function newIndexNowKey(): void
    {
        $this->settings->set('indexing_indexnow_key', bin2hex(random_bytes(16)), secret: true);
    }

    /** @return array{client_email: string, private_key: string}|null */
    public function googleCredentials(): ?array
    {
        $value = $this->settings->get('indexing_google_credentials');

        return is_array($value) && isset($value['client_email'], $value['private_key']) ? $value : null;
    }

    /** @param array{client_email: string, private_key: string}|null $credentials */
    public function setGoogleCredentials(?array $credentials): void
    {
        $this->settings->set('indexing_google_credentials', $credentials, secret: true);
    }

    public function googleProperty(): ?string
    {
        $value = $this->settings->get('indexing_google_property');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setGoogleProperty(?string $property): void
    {
        $this->settings->set('indexing_google_property', $property);
    }
}
