<?php

namespace App\Http\Requests\Submission;

use Illuminate\Foundation\Http\FormRequest;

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
            // mimetypes: = finfo on the bytes (not the client-declared type); ImageOptimizer re-checks magic bytes and decodes.
            'file' => ['required', 'file', 'max:'.$max, 'mimetypes:'.implode(',', (array) config('submission.uploads.mimes'))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose an image to upload.',
            'file.file' => 'Choose an image to upload.',
            'file.max' => 'That image is too large.',
            'file.mimetypes' => 'Upload a PNG, JPEG, WebP or GIF image.',
            'file.uploaded' => 'The upload failed. Try a smaller image.',
        ];
    }
}
