<?php

namespace App\Domain\Submission\Services;

use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Models\Submission;

/**
 * Knows where a submission's PRIVATE image objects are (extraction_results.assets, S3 keys on the screenshots disk).
 * Slots shown to people: `logo` (the chosen logo candidate or the user's upload), `screenshot` (desktop capture or
 * upload), `thumb` (desktop thumbnail). Paths come only from our own pipeline/upload code, never from a request.
 */
class SubmissionAssets
{
    public const SLOTS = ['logo', 'screenshot', 'thumb'];

    /** @return array{path: string, width: int, height: int, bytes: int, mime: string}|null */
    public static function slot(?ExtractionResult $result, string $slot): ?array
    {
        $assets = (array) ($result?->assets ?? []);

        if (preg_match('/^gallery-(\d+)$/', $slot, $m)) {
            $idx = (int) $m[1];
            $entry = $assets['screenshots']['gallery'][$idx] ?? null;

            return is_array($entry) && is_string($entry['path'] ?? null) && str_starts_with($entry['path'], 'submissions/') ? $entry : null;
        }

        $entry = match ($slot) {
            'logo' => (function () use ($assets) {
                $kind = $assets['chosen_logo']['kind'] ?? null;

                return $kind === null ? null : ($assets['images'][$kind] ?? null);
            })(),
            'screenshot' => $assets['screenshots']['desktop'] ?? null,
            'thumb' => $assets['screenshots']['desktop_thumb'] ?? ($assets['screenshots']['desktop'] ?? null),
            default => null,
        };

        return is_array($entry) && is_string($entry['path'] ?? null) && str_starts_with($entry['path'], 'submissions/') ? $entry : null;
    }

    /** Authorized, cache-busted URL for the private streaming route; null when the slot is empty. */
    public static function url(Submission $submission, ?ExtractionResult $result, string $slot): ?string
    {
        $entry = self::slot($result, $slot);
        if ($entry === null) {
            return null;
        }

        return route('submissions.assets.show', [$submission, $slot], false).'?v='.substr(hash('sha256', $entry['path']), 0, 12);
    }

    /** @return list<array{path: string, width?: int, height?: int, bytes?: int, mime?: string}> */
    public static function galleryEntries(?ExtractionResult $result): array
    {
        $assets = (array) ($result?->assets ?? []);
        $raw = $assets['screenshots']['gallery'] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (array_values($raw) as $entry) {
            if (is_array($entry) && is_string($entry['path'] ?? null) && str_starts_with($entry['path'], 'submissions/')) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /** @return list<array{index: int, url: string}> */
    public static function galleryUrls(Submission $submission, ?ExtractionResult $result): array
    {
        $out = [];
        foreach (self::galleryEntries($result) as $idx => $entry) {
            $out[] = [
                'index' => $idx,
                'url' => route('submissions.assets.show', [$submission, "gallery-{$idx}"], false).'?v='.substr(hash('sha256', $entry['path']), 0, 12),
            ];
        }

        return $out;
    }
}
