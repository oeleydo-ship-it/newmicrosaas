<?php

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\CategoryIcons;
use App\Domain\Catalog\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category ? $this->user()->can('update', $category) : $this->user()->can('create', Category::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('categories', 'slug')->ignore($category instanceof Category ? $category->id : null)],
            // Required: shown as the intro on the public category page and used as its meta description fallback.
            // Partial updates may leave it out, but may not blank it.
            'description' => [$category instanceof Category ? 'sometimes' : 'required', 'required', 'string', 'min:10', 'max:2000'],
            'icon' => ['nullable', 'string', Rule::in(CategoryIcons::ALL)],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
