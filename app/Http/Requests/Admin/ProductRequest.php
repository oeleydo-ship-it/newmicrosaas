<?php

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create + update validation (mirrored client-side in resources/js/Pages/Admin/Products/schema.ts). */
class ProductRequest extends FormRequest
{
    private function isUpdate(): bool
    {
        return $this->route('product') instanceof Product;
    }

    /** Authorised here (not only in the controller) so unauthorised users get 403 before validation runs. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $this->isUpdate() ? $user->can('update', $this->route('product')) : $user->can('create', Product::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('products', 'slug')->ignore($product instanceof Product ? $product->id : null)],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'website_url' => ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value !== null && $value !== '' && ProductCardPresenter::safeUrl((string) $value) === null) {
                    $fail('The website URL must be a valid http:// or https:// address.');
                }
            }],
            'pricing_model' => ['required', Rule::enum(PricingModel::class)],
            'product_type' => ['required', Rule::enum(ProductType::class)],
            'categories' => ['array', 'max:20'],
            'categories.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],
            'tags' => ['array', 'max:30'],
            'tags.*' => ['integer', 'distinct', Rule::exists('tags', 'id')],
            'features' => ['array', 'max:30'],
            'features.*.id' => ['nullable', 'integer'],
            'features.*.title' => ['required', 'string', 'max:255'],
            'features.*.description' => ['nullable', 'string', 'max:1000'],
        ];

        // Status is only settable on create; afterwards it changes through the moderation actions.
        if (! $this->isUpdate()) {
            $rules['status'] = ['required', Rule::in(['draft', 'published'])];
        }

        return $rules;
    }
}
