<?php

namespace App\Domain\Extraction\Data;

/** Everything read from the page's head/markup. All of it is untrusted DATA. */
final class ExtractedMetadata
{
    /**
     * @param  list<array<string, mixed>>  $jsonLd  reduced JSON-LD nodes (type, name, description, url, logo)
     * @param  list<array{platform: string, url: string, source: string, confidence: float}>  $socialLinks
     */
    public function __construct(
        public readonly ExtractedField $title,
        public readonly ExtractedField $name,
        public readonly ExtractedField $description,
        public readonly ExtractedField $canonical,
        public readonly ExtractedField $lang,
        public readonly ExtractedField $favicon,
        public readonly ExtractedField $logo,
        public readonly ExtractedField $ogTitle,
        public readonly ExtractedField $ogDescription,
        public readonly ExtractedField $ogImage,
        public readonly ExtractedField $ogType,
        public readonly ExtractedField $twitterCard,
        public readonly array $jsonLd = [],
        public readonly array $socialLinks = [],
    ) {}

    public static function empty(): self
    {
        $m = ExtractedField::missing();

        return new self($m, $m, $m, $m, $m, $m, $m, $m, $m, $m, $m, $m);
    }

    /** @return array<string, ExtractedField> */
    public function fields(): array
    {
        return [
            'title' => $this->title, 'name' => $this->name, 'description' => $this->description,
            'canonical_url' => $this->canonical, 'lang' => $this->lang, 'favicon_url' => $this->favicon,
            'logo_url' => $this->logo, 'og_title' => $this->ogTitle, 'og_description' => $this->ogDescription,
            'og_image_url' => $this->ogImage, 'og_type' => $this->ogType, 'twitter_card' => $this->twitterCard,
        ];
    }

    /**
     * Copy for the AI prompt: text fields through $text, URL fields through $url (query/fragment stripped by the caller).
     * Images, icons, JSON-LD and social links are not sent to the model.
     *
     * @param  callable(string): ?string  $text
     * @param  callable(string): ?string  $url
     */
    public function sanitizedForAi(callable $text, callable $url): self
    {
        $none = ExtractedField::missing();

        return new self(
            $this->title->map($text), $this->name->map($text), $this->description->map($text), $this->canonical->map($url),
            $this->lang->map($text), $none, $none, $this->ogTitle->map($text), $this->ogDescription->map($text),
            $none, $this->ogType->map($text), $none,
        );
    }

    /** @return array<string, mixed> the subset stored for the submission preview (plain strings only) */
    public function toPreviewArray(): array
    {
        return [
            'title' => $this->title->value,
            'name' => $this->name->value,
            'description' => $this->description->value,
            'canonical_url' => $this->canonical->value,
            'lang' => $this->lang->value,
            'logo_url' => $this->logo->value,
            'favicon_url' => $this->favicon->value,
            'og_image_url' => $this->ogImage->value,
            'og_title' => $this->ogTitle->value,
            'og_description' => $this->ogDescription->value,
            'social_links' => array_map(fn ($l) => ['platform' => $l['platform'], 'url' => $l['url']], $this->socialLinks),
        ];
    }
}
