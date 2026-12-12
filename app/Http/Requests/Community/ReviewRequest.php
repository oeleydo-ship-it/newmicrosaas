<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;

/** Create/update payload. Authorisation is done in the controller via ReviewPolicy. */
class ReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $c = config('community.reviews');

        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:'.$c['title_max']],
            'body' => ['required', 'string', 'min:'.$c['body_min'], 'max:'.$c['body_max']],
        ];
    }
}
