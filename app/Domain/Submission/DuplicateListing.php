<?php

namespace App\Domain\Submission;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * Typed "this website already has a listing" result. Thrown by CreateSubmission (nothing is created) so the
 * controller can answer with the ownership / suggest-an-edit payload.
 */
class DuplicateListing extends RuntimeException
{
    public function __construct(public readonly Product $product)
    {
        parent::__construct('Website already has a listing.');
    }

    /** Only a published, non-deleted product is public; everything else must not leak its name or slug. */
    public function isPublished(): bool
    {
        return $this->product->status === ProductStatus::Published && ! $this->product->trashed();
    }

    public function publicMessage(): string
    {
        if ($this->isPublished()) {
            return 'This website is already listed in the directory.';
        }

        return in_array($this->product->status, [ProductStatus::Draft, ProductStatus::Pending], true) && ! $this->product->trashed()
            ? 'This website is already awaiting review.'
            : "This website can't be submitted right now.";
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $published = $this->isPublished();
        $slug = $this->product->slug;

        $action = function (string $key) use ($published, $slug): ?string {
            $name = config("submission.duplicate_actions.$key");

            return $published && $name && Route::has($name) ? route($name, $slug, false) : null;
        };

        return [
            'published' => $published,
            'message' => $this->publicMessage(),
            'product' => $published ? ['name' => $this->product->name, 'slug' => $slug, 'url' => '/products/'.$slug] : null,
            'actions' => [
                'request_ownership' => $action('request_ownership'),
                'suggest_edit' => $action('suggest_edit'),
            ],
        ];
    }
}
