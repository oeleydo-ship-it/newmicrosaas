<?php

namespace App\Http\Requests\Submission;

use Illuminate\Foundation\Http\FormRequest;

/** Shared by POST /submit and POST /submit/analyze. Authorization is by route middleware. */
class SubmitUrlRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('url'))) {
            $this->merge(['url' => trim($this->input('url'))]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['url' => ['required', 'string', 'max:2048']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'url.required' => 'Enter your website URL.',
            'url.string' => "That doesn't look like a valid public website address.",
            'url.max' => "That doesn't look like a valid public website address.",
        ];
    }
}
