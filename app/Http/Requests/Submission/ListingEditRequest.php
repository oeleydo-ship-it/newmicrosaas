<?php

namespace App\Http\Requests\Submission;

use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Catalog\Support\AlternativesRequirement;
use App\Domain\Catalog\Support\DealDescription;
use App\Domain\Submission\Models\Submission;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The editable listing as submitted from the preview page. Rules come from ListingSchema::limits() (the same numbers
 * the React form gets from the generated listingLimits.ts). Ownership/status are enforced by the controller/action;
 * SubmitForReview additionally pushes the text through ListingSchema (tag stripping, control characters) again.
 */
class ListingEditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $l = ListingSchema::limits();

        return [
            'name' => ['required', 'string', 'max:'.$l['name']],
            'tagline' => ['nullable', 'string', 'max:'.$l['tagline']],
            'description' => ['nullable', 'string', 'max:'.$l['description']],
            'categories' => ['present', 'array', 'max:'.$l['categories']['maxItems']],
            'categories.*' => ['integer', 'distinct', 'exists:categories,id'],
            'tags' => ['present', 'array', 'max:'.$l['tags']['maxItems']],
            'tags.*' => ['string', 'max:'.$l['tags']['maxLength']],
            'features' => ['present', 'array', 'max:'.$l['features']['maxItems']],
            'features.*' => ['string', 'max:'.$l['features']['maxLength']],
            'pricing_model' => ['required', 'string', 'in:'.implode(',', $l['pricingModels'])],
            'starting_price' => ['nullable', 'string', 'max:40'],
            'affiliate_commission' => ['nullable', 'string', 'max:60'],
            'promo_code' => ['nullable', 'string', 'max:60'],
            'promo_description' => ['nullable', 'string', 'max:'.DealDescription::MAX],
            'launch_mode' => ['sometimes', 'string', 'in:existing,scheduled'],
            'launch_date' => ['nullable', 'required_if:launch_mode,scheduled', 'date', 'after_or_equal:today'],
            'founders' => ['sometimes', 'array', 'max:10'],
            'founders.*' => ['string', 'max:80'],
            'tech_stack' => ['sometimes', 'array', 'max:20'],
            'tech_stack.*' => ['string', 'max:50'],
            'indie_tags' => ['sometimes', 'array', 'max:10'],
            'indie_tags.*' => ['string', 'max:40'],
            // At least one alternative is required unless the maker declares the product unique.
            'is_unique' => ['sometimes', 'boolean'],
            'alternatives_to' => [Rule::requiredIf(fn () => ! $this->boolean('is_unique')), 'array', 'max:3'],
            'alternatives_to.*' => ['string', 'max:60'],
            'status_badges' => ['sometimes', 'array', 'max:4'],
            'status_badges.*' => ['string', 'in:'.implode(',', \App\Domain\Catalog\Support\FounderBadges::keys())],
            'links' => ['present', 'array', 'max:'.$l['links']['maxItems']],
            'links.*.label' => ['required', 'string', 'max:'.$l['links']['labelMax']],
            'links.*.url' => ['required', 'string', 'max:'.$l['links']['urlMax'], $this->httpUrl()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Give the product a name.',
            'categories.*.exists' => 'Pick categories from the list.',
            'links.*.url' => 'Links must be full http:// or https:// addresses.',
            'launch_date.required_if' => 'Choose a launch date when scheduling a launch.',
            'launch_date.after_or_equal' => 'Launch date must be today or a future date.',
            'alternatives_to.required' => AlternativesRequirement::MESSAGE,
        ];
    }

    /** Whitespace-only entries are dropped when saving, so they do not count towards the one required alternative. */
    public function after(): array
    {
        return [
            fn (Validator $v) => AlternativesRequirement::check($v, $this->boolean('is_unique'), $this->input('alternatives_to')),
            // A deal/perk description is required the first time a product is submitted for review. Re-edits of an
            // already linked product keep the old optional behaviour so existing listings are never blocked.
            fn (Validator $v) => $this->isNewListing() ? DealDescription::check($v, $this->input('promo_description')) : null,
        ];
    }

    /** True while the submission has not created its product yet (manual and analyzed flows alike). */
    public function isNewListing(): bool
    {
        $submission = $this->route('submission');

        return $submission instanceof Submission && $submission->product_id === null;
    }

    private function httpUrl(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $parts = is_string($value) ? parse_url($value) : false;
            $ok = $parts !== false
                && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                && ($parts['host'] ?? '') !== ''
                && ! isset($parts['user']) && ! isset($parts['pass'])
                && ! preg_match('/[\s\x00-\x1F\x7F]/', (string) $value);
            if (! $ok) {
                $fail('Links must be full http:// or https:// addresses.');
            }
        };
    }
}
