<?php

namespace App\Domain\Submission;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlias;
use App\Domain\Extraction\Models\ExtractionResult;
use App\Domain\Submission\Models\Submission;
use App\Support\Security\NormalizedUrl;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;

/**
 * Finds the existing product (any status, soft-deleted included, so a host stays reserved) that a submitted
 * website already belongs to. Pure lookups: nothing is fetched.
 *
 * Identity is the HOST with a leading "www." removed, matched exactly:
 *   (a) the host of a product's website_url,
 *   (b) a product_aliases.domain,
 *   (c) the host of a redirect destination (fetched_final_url) recorded on a product's extraction result,
 * plus (d) exact canonical-URL equality against a product-linked submission's canonical_url / normalized_url.
 *
 * What is deliberately NOT a duplicate:
 *   - different subdomains of a shared hosting suffix (a.github.io vs b.github.io): full host is the key, and a
 *     product on the bare suffix reserves nothing (config submission.shared_hosting_suffixes);
 *   - app.example.com vs example.com: only "www." is ignored (see config for the rationale);
 *   - hosts where identity is the path (github.com/acme/tool): only canonical equality applies
 *     (config submission.path_scoped_hosts).
 *
 * website_url is free text, so (a)/(c) narrow candidates with an anchored case-insensitive regex in SQL and then
 * confirm each with UrlNormalizer in PHP (no prefix/substring matches such as acme.com.evil.net).
 */
class DuplicateDetector
{
    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public function find(NormalizedUrl $url): ?Product
    {
        $key = $this->hostKey($url->host);
        $ids = [];

        // (d) exact canonical equality, valid on every host.
        $canonical = $url->canonical;
        $this->addIds($ids, Submission::query()->whereNotNull('product_id')
            ->where(fn ($q) => $q->where('canonical_url', $canonical)->orWhere('normalized_url', $canonical))
            ->pluck('product_id'));

        if ($key !== null) {
            $pathScoped = in_array($key, (array) config('submission.path_scoped_hosts', []), true);
            $pattern = '^https?://(www\.)?'.str_replace('.', '\.', $key).'([:/?#]|$)';

            // (a) product website_url
            $products = Product::withTrashed()->whereNotNull('website_url')->whereRaw('website_url ~* ?', [$pattern])->get(['id', 'website_url']);
            foreach ($products as $p) {
                $n = $this->tryNormalize($p->website_url);
                if ($n !== null && $this->hostKey($n->host) === $key && (! $pathScoped || $n->canonical === $canonical)) {
                    $ids[$p->id] = true;
                }
            }

            if (! $pathScoped) {
                // (b) aliases
                $this->addIds($ids, ProductAlias::query()->where('domain', $key)->pluck('product_id'));

                // (c) redirect destinations recorded on a product's extraction results
                $results = ExtractionResult::query()
                    ->join('submissions', 'submissions.id', '=', 'extraction_results.submission_id')
                    ->whereNotNull('submissions.product_id')
                    ->whereRaw('extraction_results.fetched_final_url ~* ?', [$pattern])
                    ->get(['extraction_results.fetched_final_url', 'submissions.product_id']);
                foreach ($results as $r) {
                    $n = $this->tryNormalize((string) $r->fetched_final_url);
                    if ($n !== null && $this->hostKey($n->host) === $key) {
                        $ids[(int) $r->product_id] = true;
                    }
                }
            }
        }

        if ($ids === []) {
            return null;
        }

        // Prefer the public listing, then live pending/draft, then anything else (lowest id for stability).
        return Product::withTrashed()->whereIn('id', array_keys($ids))->get()
            ->sortBy(fn (Product $p) => [$this->rank($p), $p->id])
            ->first();
    }

    /** Lowercase host without "www."; null for a bare shared hosting suffix, which identifies nobody. */
    public function hostKey(string $host): ?string
    {
        $host = strtolower($host);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return in_array($host, (array) config('submission.shared_hosting_suffixes', []), true) ? null : $host;
    }

    private function rank(Product $p): int
    {
        if ($p->trashed()) {
            return 9;
        }

        return match ($p->status) {
            ProductStatus::Published => 0,
            ProductStatus::Pending => 1,
            ProductStatus::Draft => 2,
            default => 5,
        };
    }

    private function tryNormalize(string $url): ?NormalizedUrl
    {
        try {
            return $this->normalizer->normalize(trim($url));
        } catch (UnsafeUrlException) {
            return null;
        }
    }

    /** @param array<int, true> $ids */
    private function addIds(array &$ids, iterable $values): void
    {
        foreach ($values as $id) {
            $ids[(int) $id] = true;
        }
    }
}
