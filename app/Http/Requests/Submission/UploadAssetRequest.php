<?php

namespace App\Http\Requests\Submission;

use App\Support\Security\SvgSanitizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $slot = $this->route('slot');
        $max = (int) config($slot === 'logo' ? 'submission.uploads.logo_max_kb' : 'submission.uploads.screenshot_max_kb');

        return [
            'file' => [
                'required',
                'file',
                'max:'.$max,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('Choose an image to upload.');

                        return;
                    }

                    $ext = strtolower($value->getClientOriginalExtension());
                    if (in_array($ext, ['php', 'phtml', 'phar', 'html', 'htm', 'js', 'exe', 'sh'], true)) {
                        $fail('Upload a PNG, JPEG, WebP, GIF or SVG image.');

                        return;
                    }

                    $mime = strtolower((string) $value->getMimeType());
                    $allowedRaster = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
                    if (in_array($mime, $allowedRaster, true)) {
                        return;
                    }

                    // Accept SVG when finfo reports image/svg+xml or text/plain|text/xml with .svg extension + valid SVG root.
                    if ($mime === 'image/svg+xml' || ($ext === 'svg' && in_array($mime, ['text/plain', 'text/xml', 'application/xml', 'image/svg'], true))) {
                        $bytes = (string) $value->get();
                        if (SvgSanitizer::sanitize($bytes) !== null) {
                            return;
                        }
                    }

                    $fail('Upload a PNG, JPEG, WebP, GIF or SVG image.');
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose an image to upload.',
            'file.file' => 'Choose an image to upload.',
            'file.max' => 'That image is too large.',
            'file.uploaded' => 'The upload failed because the file exceeds the server upload limit. Try a smaller image or increase upload_max_filesize in PHP.',
        ];
    }
}
