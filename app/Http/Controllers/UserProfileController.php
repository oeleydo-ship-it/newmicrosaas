<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Services\FounderProducts;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Services\PublicIdentity;
use App\Support\Seo\PageTitle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /u/{username}. Always public: display name, username, avatar initial, join date. When the owner switched the profile to
 * private, bio, website and the reviews list go to the owner and admins only. The email is shown to the owner and
 * admins only. Bookmarks and notification settings are never part of this page.
 */
class UserProfileController extends Controller
{
    public function show(Request $request, string $username): Response
    {
        $profile = Profile::query()->where('username', strtolower($username))->with('user')->firstOrFail();
        $user = $profile->user;
        $viewer = $request->user();

        $isSelf = $viewer !== null && $viewer->id === $user->id;
        $isAdmin = $viewer !== null && $viewer->hasAnyRole(['admin', 'super_admin']);
        $privileged = $isSelf || $isAdmin;
        $showDetails = $profile->is_public || $privileged;

        $reviews = null;
        $reviewCount = 0;
        if ($showDetails) {
            $query = Review::query()->visible()->where('user_id', $user->id)->whereIn('product_id', HomeFeed::published()->select('id'));
            $reviewCount = (clone $query)->count();
            $reviews = $query->with('product:id,name,slug,logo_path')->latest('id')
                ->paginate((int) config('community.profile.reviews_per_page'), ['*'], 'reviews_page')->withQueryString()
                ->through(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'created_at' => $r->created_at?->toIso8601String(),
                    'product' => ['name' => $r->product->name, 'slug' => $r->product->slug, 'logo_url' => ProductCardPresenter::logoUrl($r->product->logo_path)],
                ]);
        }

        // Founder attribution: published listings are public facts, shown even on private profiles.
        $products = FounderProducts::forUsers([$user->id], 12)[$user->id] ?? [];
        $threadsCount = ForumPost::query()->where('user_id', $user->id)->whereNull('hidden_at')->count();
        $repliesCount = ForumComment::query()->where('user_id', $user->id)->whereNull('hidden_at')->count();

        // Private or empty profiles stay out of the index (links on them are still followed).
        $thin = $threadsCount === 0 && $repliesCount === 0 && $reviewCount === 0 && $products === [];
        $name = PublicIdentity::name($user);
        $bio = $showDetails ? trim((string) $profile->bio) : '';

        return Inertia::render('Users/Show', [
            'profile' => [
                'username' => $profile->username,
                'name' => PublicIdentity::name($user),
                'initial' => PublicIdentity::initial($user),
                'joined_at' => $user->created_at?->toIso8601String(),
                'is_verified' => $user->hasVerifiedEmail() || $user->hasAnyRole(['admin', 'super_admin']),
                'is_private' => ! $profile->is_public,
                'is_self' => $isSelf,
                'details_visible' => $showDetails,
                'bio' => $showDetails ? $profile->bio : null,
                'website' => $showDetails ? ProductCardPresenter::safeUrl($profile->website) : null,
                'email' => $privileged ? $user->email : null,
                'reviews_count' => $reviewCount,
                'threads_count' => $threadsCount,
                'replies_count' => $repliesCount,
            ],
            'products' => $products,
            'reviews' => $reviews,
            'seo' => [
                'title' => PageTitle::extend(PageTitle::fit("{$name} (@{$profile->username})"), 'Community profile'),
                'description' => $bio !== '' ? $bio : "{$name} on the community: products, reviews and discussions.",
                'canonical' => url('/u/'.$profile->username),
                'type' => 'profile',
                'noindex' => ! $profile->is_public || $thin,
            ],
        ]);
    }
}
