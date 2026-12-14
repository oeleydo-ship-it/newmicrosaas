<?php

namespace App\Http\Requests\Community;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => is_string($this->input('username')) ? strtolower(trim($this->input('username'))) : $this->input('username'),
            'is_public' => $this->boolean('is_public', true),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $min = (int) config('community.profile.username_min');
        $max = (int) config('community.profile.username_max');

        return [
            'username' => [
                'required', 'string', "min:$min", "max:$max", 'regex:/^[a-z0-9][a-z0-9_]*$/',
                Rule::unique('profiles', 'username')->ignore($this->user()->profile?->id),
            ],
            'display_name' => ['nullable', 'string', 'max:'.config('community.profile.display_name_max')],
            'bio' => ['nullable', 'string', 'max:'.config('community.profile.bio_max')],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'is_public' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => 'Use lowercase letters, numbers and underscores only, starting with a letter or number.',
            'username.unique' => 'That username is taken.',
        ];
    }
}
