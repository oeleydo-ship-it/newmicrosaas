<?php

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\Models\Tag;
use Illuminate\Foundation\Http\FormRequest;

class TagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tag = $this->route('tag');

        return $tag instanceof Tag ? $this->user()->can('update', $tag) : $this->user()->can('create', Tag::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tag = $this->route('tag');

        return [
            'name' => ['required', 'string', 'max:100', function (string $attribute, mixed $value, \Closure $fail) use ($tag) {
                $exists = Tag::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])
                    ->when($tag instanceof Tag, fn ($q) => $q->whereKeyNot($tag->id))
                    ->exists();
                if ($exists) {
                    $fail('A tag with that name already exists.');
                }
            }],
        ];
    }
}
