<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Extraction\Exceptions\ImageRejectedException;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replaces the logo or the screenshot of a READY submission with a user upload. There is exactly one image path:
 * the bytes go through ImageOptimizer (magic-byte sniff, SVG refused, header-only size check, decode, scale, re-encode
 * to WebP, all metadata dropped) and are stored on the same private disk under submissions/{id}/. The draft's
 * extraction_results.assets then points at the upload, so the preview, the moderation queue and the later publication
 * all read it from the same place.
 */
class UploadSubmissionAsset
{
    private const MESSAGES = [
        'svg_not_supported' => "SVG images aren't supported. Upload a PNG, JPEG or WebP image.",
        'unsupported_type' => 'Upload a PNG, JPEG, WebP or GIF image.',
        'too_large' => 'That image file is too large.',
        'dimensions_too_large' => 'That image is too large in pixels. Use one up to 8192 pixels on each side and 40 megapixels in total.',
        'animated_gif' => "Animated images aren't supported.",
    ];

    public function __construct(private readonly ImageOptimizer $optimizer) {}

    /** @throws ValidationException */
    public function handle(Submission $submission, string $slot, UploadedFile $file): void
    {
        $bytes = (string) $file->get();
        $profile = $slot === 'logo' ? 'logo' : 'screenshot';

        $disk = Storage::disk((string) config('screenshots.disk'));
        $isSvg = \App\Support\Security\SvgSanitizer::isSvg($bytes);

        if ($isSvg) {
            $cleanSvg = \App\Support\Security\SvgSanitizer::sanitize($bytes);
            if ($cleanSvg === null) {
                throw ValidationException::withMessages(['file' => "We couldn't read that SVG image. Try a different file."]);
            }
            $hash = substr(hash('sha256', $cleanSvg), 0, 16);
            $path = sprintf('submissions/%d/upload-%s-%s.svg', $submission->id, $slot, $hash);
            try {
                $ok = $disk->put($path, $cleanSvg, ['visibility' => 'private', 'mimetype' => 'image/svg+xml']);
            } catch (Throwable $e) {
                Log::error('Submission SVG upload storage error.', ['submission_id' => $submission->id, 'error' => $e->getMessage()]);
                throw ValidationException::withMessages(['file' => "We couldn't store that image right now (storage error)."]);
            }
            if ($ok === false) {
                throw ValidationException::withMessages(['file' => "We couldn't store that image right now. Please try again."]);
            }
            $stored = ['path' => $path, 'width' => 512, 'height' => 512, 'bytes' => strlen($cleanSvg), 'mime' => 'image/svg+xml'];
            $storedThumb = $slot === 'screenshot' ? $stored : null;
        } else {
            try {
                $image = $this->optimizer->optimize($bytes, $profile);
                $thumb = $slot === 'screenshot' ? $this->optimizer->thumbnail($bytes, 640) : null;
            } catch (ImageRejectedException $e) {
                throw ValidationException::withMessages(['file' => self::MESSAGES[$e->reason] ?? "We couldn't read that image. Try a different file."]);
            }

            $write = function (string $kind, $img) use ($disk, $submission): array {
                $path = sprintf('submissions/%d/upload-%s-%s.webp', $submission->id, $kind, substr($img->sha256, 0, 16));
                try {
                    $ok = $disk->put($path, $img->bytes, ['visibility' => 'private', 'mimetype' => $img->mime]);
                } catch (Throwable $e) {
                    Log::error('Submission asset upload storage error.', [
                        'submission_id' => $submission->id,
                        'disk' => config('screenshots.disk'),
                        'error' => $e->getMessage(),
                    ]);
                    throw ValidationException::withMessages(['file' => "We couldn't store that image right now (storage error). Please check storage permissions or disk configuration."]);
                }
                if ($ok === false) {
                    throw ValidationException::withMessages(['file' => "We couldn't store that image right now. Please try again."]);
                }

                return ['path' => $path, 'width' => $img->width, 'height' => $img->height, 'bytes' => $img->size(), 'mime' => $img->mime];
            };
            $stored = $write($slot, $image);
            $storedThumb = $thumb !== null ? $write('thumb', $thumb) : null;
        }

        $obsolete = [];
        try {
            DB::transaction(function () use ($submission, $slot, $stored, $storedThumb, &$obsolete) {
                $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);
                if (! in_array($locked->status, [SubmissionStatus::Ready, SubmissionStatus::Submitted, SubmissionStatus::Approved, SubmissionStatus::Rejected], true)) {
                    throw ValidationException::withMessages(['file' => 'This submission can no longer be edited.']);
                }
                $result = ExtractionResult::query()->where('submission_id', $locked->id)->lockForUpdate()->first();
                if ($result === null) {
                    $result = ExtractionResult::create([
                        'submission_id' => $locked->id,
                        'data' => [],
                        'confidence' => [],
                        'sources' => [],
                        'assets' => ['screenshots' => [], 'images' => [], 'chosen_logo' => null, 'skipped' => []],
                    ]);
                }
                $assets = (array) $result->assets;
                $assets += ['screenshots' => [], 'images' => [], 'chosen_logo' => null, 'skipped' => []];

                if ($slot === 'logo') {
                    $obsolete[] = $assets['images']['logo']['path'] ?? null;
                    $assets['images']['logo'] = $stored + ['source_url' => null, 'origin' => 'upload'];
                    $assets['chosen_logo'] = ['kind' => 'logo', 'reason' => 'user_upload'];
                } elseif ($slot === 'gallery') {
                    $gallery = is_array($assets['screenshots']['gallery'] ?? null) ? array_values($assets['screenshots']['gallery']) : [];
                    if (count($gallery) >= 7) {
                        throw ValidationException::withMessages(['file' => 'You can add up to 7 additional screenshots (8 total).']);
                    }
                    $gallery[] = $stored + ['origin' => 'upload'];
                    $assets['screenshots']['gallery'] = $gallery;
                } else {
                    $obsolete[] = $assets['screenshots']['desktop']['path'] ?? null;
                    $obsolete[] = $assets['screenshots']['desktop_thumb']['path'] ?? null;
                    $assets['screenshots']['desktop'] = $stored + ['origin' => 'upload'];
                    $assets['screenshots']['desktop_thumb'] = ($storedThumb ?? $stored) + ['origin' => 'upload'];
                }
                $result->forceFill(['assets' => $assets])->save();
            });
        } catch (Throwable $e) {
            // The row did not change: the freshly written objects are garbage.
            $this->forget([$stored['path'], $storedThumb['path'] ?? null]);
            throw $e;
        }

        // Only user uploads are removed here; the pipeline's own objects stay (a retry or admin review may need them).
        $this->forget(array_filter($obsolete, fn ($p) => is_string($p) && str_contains($p, '/upload-') && ! in_array($p, [$stored['path'], $storedThumb['path'] ?? null], true)));
    }

    public function deleteGallery(Submission $submission, int $index): void
    {
        $removedPath = null;
        DB::transaction(function () use ($submission, $index, &$removedPath) {
            $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            $result = ExtractionResult::query()->where('submission_id', $locked->id)->lockForUpdate()->first();
            if ($result === null) {
                return;
            }
            $assets = (array) $result->assets;
            $gallery = is_array($assets['screenshots']['gallery'] ?? null) ? array_values($assets['screenshots']['gallery']) : [];
            if (! isset($gallery[$index])) {
                return;
            }
            $removedPath = $gallery[$index]['path'] ?? null;
            array_splice($gallery, $index, 1);
            $assets['screenshots']['gallery'] = array_values($gallery);
            $result->forceFill(['assets' => $assets])->save();
        });

        if (is_string($removedPath) && str_contains($removedPath, '/upload-')) {
            $this->forget([$removedPath]);
        }
    }

    /** @param  array<int, ?string>  $paths */
    private function forget(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        if ($paths === []) {
            return;
        }
        try {
            Storage::disk((string) config('screenshots.disk'))->delete($paths);
        } catch (Throwable $e) {
            Log::notice('Could not delete a replaced upload.', ['error' => $e::class]);
        }
    }
}
