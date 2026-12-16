<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductChangelog;
use App\Domain\Catalog\Services\HomeFeed;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Build-in-Public product changelogs posted by the product's founder/owner or admins. */
class ProductChangelogController extends Controller
{
    public function store(Request $request, string $slug): RedirectResponse
    {
        $product = Product::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($this->canManage($user, $product), 403, 'Only the product owner or founder can post changelog updates.');

        $validated = $request->validate([
            'version' => ['nullable', 'string', 'max:40'],
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        ProductChangelog::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'version' => trim((string) ($validated['version'] ?? '')) ?: null,
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
        ]);

        $product->forceFill(['last_activity_at' => now()])->saveQuietly();
        HomeFeed::forget();

        return back()->with('toast', [
            'id' => Str::random(8),
            'message' => 'Changelog update published.',
            'variant' => 'success',
        ]);
    }

    public function destroy(Request $request, ProductChangelog $changelog): RedirectResponse
    {
        $product = $changelog->product;
        abort_unless($product !== null && $this->canManage($request->user(), $product), 403);

        $changelog->delete();
        HomeFeed::forget();

        return back()->with('toast', [
            'id' => Str::random(8),
            'message' => 'Changelog entry removed.',
            'variant' => 'success',
        ]);
    }

    private function canManage(?User $user, Product $product): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return true;
        }

        return $product->owner_id === $user->id || $product->submitted_by === $user->id;
    }
}
