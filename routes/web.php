<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AlternativesController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ComparisonController;
use App\Http\Controllers\Dashboard;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\LaunchBadgeController;
use App\Http\Controllers\LaunchCommentController;
use App\Http\Controllers\LaunchController;
use App\Http\Controllers\LaunchVoteController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\OutboundController;
use App\Http\Controllers\Owner;
use App\Http\Controllers\ProductCommentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StaticPageController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionPreviewController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', App\Http\Controllers\HomeController::class)->name('home');
Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1')->name('setup.store');
Route::withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    \App\Http\Middleware\HandleInertiaRequests::class,
    \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
    \App\Http\Middleware\EnsureInstalled::class,
    \App\Http\Middleware\CheckMaintenanceMode::class,
])->group(function () {
    Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('seo.robots');
    Route::get('/llms.txt', [App\Http\Controllers\DiscoveryFeedController::class, 'llmsTxt'])->name('seo.llms');
    Route::get('/llms-full.txt', [App\Http\Controllers\DiscoveryFeedController::class, 'llmsFullTxt'])->name('seo.llms-full');
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('seo.sitemap');
    // IndexNow key file: proves to Bing that the announcements come from this site.
    Route::get('/{key}.txt', [SitemapController::class, 'indexNowKey'])->where('key', '[A-Za-z0-9-]{8,128}')->name('seo.indexnow');
    Route::get('/sitemap-all.xml', [SitemapController::class, 'all'])->name('seo.sitemap.all');
    Route::get('/sitemaps/{file}.xml', [SitemapController::class, 'chunk'])->name('seo.sitemap.chunk');
    // Embeddable social-proof widget (cookie-free, cacheable; pasted into makers' own sites).
    Route::get('/widgets/{slug}.js', [App\Http\Controllers\WidgetScriptController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->middleware('throttle:widget')
        ->name('widgets.script');
    // Social-proof popups (cookie-free; embedded on makers' sites). Keys are random, not product slugs.
    Route::get('/sp/{key}.js', [App\Http\Controllers\SocialProofController::class, 'script'])
        ->where('key', 'sp_[a-z0-9]{24}')->middleware('throttle:widget')->name('social-proof.script');
    Route::get('/sp/{key}/feed.json', [App\Http\Controllers\SocialProofController::class, 'feed'])
        ->where('key', 'sp_[a-z0-9]{24}')->middleware('throttle:widget')->name('social-proof.feed');
    Route::post('/sp/{key}/track', [App\Http\Controllers\SocialProofController::class, 'track'])
        ->where('key', 'sp_[a-z0-9]{24}')->middleware('throttle:social-proof-track')->name('social-proof.track');
});
Route::get('/api/v1/feed.json', [App\Http\Controllers\DiscoveryFeedController::class, 'jsonFeed'])->name('api.feed.json');
Route::get('/random', [App\Http\Controllers\DiscoveryFeedController::class, 'random'])->name('products.random');
Route::get('/deals', [App\Http\Controllers\DealsController::class, 'index'])->name('products.deals');

Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/discover', [ProductController::class, 'index'])->name('discover');
// Free public tools (top navigation): pages are cacheable GETs, checks are throttled JSON POSTs.
Route::get('/tools', [App\Http\Controllers\SiteToolsController::class, 'index'])->name('tools.index');
Route::get('/tools/uptime-checker', [App\Http\Controllers\SiteToolsController::class, 'uptimePage'])->name('tools.uptime');
Route::get('/tools/seo-checker', [App\Http\Controllers\SiteToolsController::class, 'seoPage'])->name('tools.seo');
// Fully client-side tools: no POST endpoint, nothing leaves the browser.
Route::get('/tools/utm-builder', [App\Http\Controllers\SiteToolsController::class, 'utmPage'])->name('tools.utm');
Route::get('/tools/contrast-checker', [App\Http\Controllers\SiteToolsController::class, 'contrastPage'])->name('tools.contrast');
// Site Scan: public landing page; reports belong to the signed-in person who ran them (404 for everyone else).
Route::get('/tools/site-scan', [App\Http\Controllers\SiteScanController::class, 'index'])->name('tools.site-scan');
Route::middleware('auth')->group(function () {
    Route::get('/tools/site-scan/start', [App\Http\Controllers\SiteScanController::class, 'start'])->name('tools.site-scan.start');
    Route::post('/tools/site-scan', [App\Http\Controllers\SiteScanController::class, 'store'])->middleware(['verified', 'throttle:site-tools'])->name('tools.site-scan.store');
    Route::get('/tools/site-scan/{scan}', [App\Http\Controllers\SiteScanController::class, 'show'])->whereUlid('scan')->name('tools.site-scan.show');
    Route::get('/tools/site-scan/{scan}/pages/{page}', [App\Http\Controllers\SiteScanController::class, 'page'])->whereUlid('scan')->whereNumber('page')->name('tools.site-scan.page');
    Route::delete('/tools/site-scan/{scan}', [App\Http\Controllers\SiteScanController::class, 'destroy'])->whereUlid('scan')->middleware('throttle:dashboard-write')->name('tools.site-scan.destroy');
});
Route::get('/tools/seo-checker/rendered/{key}', [App\Http\Controllers\SiteToolsController::class, 'seoRendered'])
    ->where('key', '[a-f0-9]{40}')->middleware('throttle:60,1')->name('tools.seo.rendered');
Route::middleware('throttle:site-tools')->group(function () {
    Route::post('/tools/uptime-checker', [App\Http\Controllers\SiteToolsController::class, 'uptimeCheck'])->name('tools.uptime.check');
    Route::post('/tools/seo-checker', [App\Http\Controllers\SiteToolsController::class, 'seoCheck'])->name('tools.seo.check');
});

Route::get('/pricing', App\Http\Controllers\PricingController::class)->name('pricing');
Route::get('/about', [StaticPageController::class, 'about'])->name('static.about');
Route::get('/contact', [StaticPageController::class, 'contact'])->name('static.contact');
Route::post('/contact', [StaticPageController::class, 'sendContact'])->middleware('throttle:5,1')->name('static.contact.send');

// Newsletter sponsorship: public explainer + inquiry form (stored for admins; no email, no payment).
Route::get('/newsletter/sponsor', [\App\Http\Controllers\SponsorshipInquiryController::class, 'create'])->name('newsletter.sponsor');
Route::post('/newsletter/sponsor', [\App\Http\Controllers\SponsorshipInquiryController::class, 'store'])
    ->middleware('throttle:sponsor-inquiry')
    ->name('newsletter.sponsor.store');
Route::get('/privacy', [StaticPageController::class, 'privacy'])->name('static.privacy');
Route::get('/terms', [StaticPageController::class, 'terms'])->name('static.terms');
Route::get('/p/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/discover', [ProductController::class, 'index'])->name('discover');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/badge/{slug}.svg', [App\Http\Controllers\ProductBadgeController::class, 'svg'])->name('products.badge.svg');
Route::get('/og/products/{slug}.png', [App\Http\Controllers\ProductBadgeController::class, 'ogImage'])->name('products.og');
Route::post('/products/{slug}/verify-backlink', [App\Http\Controllers\ProductBadgeController::class, 'verifyBacklink'])->middleware(['auth', 'verified'])->name('products.verify-backlink');
Route::get('/go/{slug}', [OutboundController::class, 'show'])->middleware('throttle:vote')->name('products.outbound');
Route::get('/products/{slug}/alternatives', [AlternativesController::class, 'show'])->name('products.alternatives');
Route::get('/alternatives', [AlternativesController::class, 'index'])->name('alternatives.index');
Route::get('/alternatives/{toolSlug}', [AlternativesController::class, 'byTool'])->where('toolSlug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('alternatives.tool');
Route::get('/compare', [ComparisonController::class, 'index'])->name('compare.index');
Route::get('/compare/{slugs}', [ComparisonController::class, 'show'])->where('slugs', '.+-vs-.+')->name('compare.show');

// Collections: public listing & detail (private collections return 404 to non-owners/non-admins).
Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
Route::get('/collections/{slug}', [CollectionController::class, 'show'])->name('collections.show');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard/collections/create', [CollectionController::class, 'create'])->name('collections.create');
    Route::get('/collections/{slug}/edit', [CollectionController::class, 'edit'])->name('collections.edit');
    Route::middleware('throttle:dashboard-write')->group(function () {
        Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
        Route::put('/collections/{slug}', [CollectionController::class, 'update'])->name('collections.update');
        Route::delete('/collections/{slug}', [CollectionController::class, 'destroy'])->name('collections.destroy');
        Route::post('/collections/{slug}/products', [CollectionController::class, 'addProduct'])->name('collections.products.add');
        Route::delete('/collections/{slug}/products/{product}', [CollectionController::class, 'removeProduct'])->name('collections.products.remove');
        Route::put('/collections/{slug}/reorder', [CollectionController::class, 'reorder'])->name('collections.reorder');
    });
});
Route::middleware(['auth', 'throttle:vote'])->group(function () {
    Route::post('/products/{slug}/vote', [VoteController::class, 'store'])->name('products.vote');
    Route::delete('/products/{slug}/vote', [VoteController::class, 'destroy'])->name('products.unvote');
});
Route::middleware(['auth', 'throttle:bookmark'])->group(function () {
    Route::post('/products/{slug}/bookmark', [BookmarkController::class, 'store'])->name('products.bookmark');
    Route::delete('/products/{slug}/bookmark', [BookmarkController::class, 'destroy'])->name('products.unbookmark');
});
Route::middleware(['auth', 'verified', 'throttle:review'])->group(function () {
    Route::post('/products/{slug}/comments', [ProductCommentController::class, 'store'])->name('product-comments.store');
    Route::delete('/product-comments/{comment}', [ProductCommentController::class, 'destroy'])->name('product-comments.destroy');
    Route::post('/products/{slug}/changelogs', [App\Http\Controllers\ProductChangelogController::class, 'store'])->name('product-changelogs.store');
    Route::delete('/product-changelogs/{changelog}', [App\Http\Controllers\ProductChangelogController::class, 'destroy'])->name('product-changelogs.destroy');
});
Route::middleware(['auth', 'throttle:vote'])->group(function () {
    Route::post('/product-comments/{comment}/upvote', [ProductCommentController::class, 'toggleUpvote'])->name('product-comments.upvote');
});
// Reviews: reading is public (on the product page); every write needs a verified account.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/products/{slug}/reviews', [ReviewController::class, 'store'])->middleware('throttle:review-create')->name('reviews.store');
    Route::middleware('throttle:review')->group(function () {
        Route::put('/reviews/{review}', [ReviewController::class, 'update'])->name('reviews.update');
        Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
        Route::post('/reviews/{review}/helpful', [ReviewController::class, 'helpful'])->name('reviews.helpful');
        Route::delete('/reviews/{review}/helpful', [ReviewController::class, 'unhelpful'])->name('reviews.unhelpful');
        Route::post('/reviews/{review}/report', [ReviewController::class, 'report'])->name('reviews.report');
        Route::put('/reviews/{review}/response', [ReviewController::class, 'respond'])->name('reviews.respond');
        Route::delete('/reviews/{review}/response', [ReviewController::class, 'removeResponse'])->name('reviews.response.destroy');
    });
});
Route::get('/media/products/{product}/{file}', [App\Http\Controllers\MediaController::class, 'product'])->whereNumber('product')->name('media.product');
Route::get('/media/blog/{file}', [App\Http\Controllers\MediaController::class, 'blog'])->name('media.blog');
Route::get('/media/forum/{file}', [App\Http\Controllers\MediaController::class, 'forum'])->name('media.forum');
Route::get('/media/branding/{file}', [App\Http\Controllers\MediaController::class, 'branding'])->name('media.branding');
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');

// Community Forum (Reddit-style discussions, topics, voting, threaded replies).
Route::get('/forum', [ForumController::class, 'index'])->name('forum.index');
Route::get('/forum/t/{topic}', [ForumController::class, 'index'])->name('forum.topic');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/forum/create', [ForumController::class, 'create'])->name('forum.create');
    Route::post('/forum', [ForumController::class, 'store'])->middleware('throttle:review-create')->name('forum.store');
    Route::post('/forum/upload-image', [ForumController::class, 'uploadImage'])->middleware('throttle:review')->name('forum.upload-image');
    Route::get('/forum/{slug}/edit', [ForumController::class, 'edit'])->name('forum.edit');
    Route::put('/forum/{slug}', [ForumController::class, 'update'])->middleware('throttle:review')->name('forum.update');
    Route::post('/forum/{slug}/flag', [ForumController::class, 'flagPost'])->middleware('throttle:review')->name('forum.flag');
    Route::post('/forum/{slug}/comments', [ForumController::class, 'storeComment'])->middleware('throttle:review')->name('forum.comments.store');
    Route::post('/forum/comments/{comment}/flag', [ForumController::class, 'flagComment'])->middleware('throttle:review')->name('forum.comments.flag');
    Route::delete('/forum/{slug}', [ForumController::class, 'destroyPost'])->name('forum.destroy');
    Route::delete('/forum/comments/{comment}', [ForumController::class, 'destroyComment'])->name('forum.comments.destroy');
});
Route::middleware(['auth', 'throttle:vote'])->group(function () {
    Route::post('/forum/{slug}/vote', [ForumController::class, 'votePost'])->name('forum.vote');
    Route::post('/forum/comments/{comment}/vote', [ForumController::class, 'voteComment'])->name('forum.comments.vote');
});
Route::middleware(['auth', 'verified', 'role:moderator,admin,super_admin'])->group(function () {
    Route::post('/forum/{slug}/pin', [ForumController::class, 'togglePin'])->name('forum.pin');
    Route::post('/forum/{slug}/lock', [ForumController::class, 'toggleLock'])->name('forum.lock');
});
Route::get('/forum/{slug}', [ForumController::class, 'show'])->name('forum.show');

// Launches: public hub, detail pages, finalized award badges, launch voting and discussion comments.
Route::get('/launches', [LaunchController::class, 'index'])->name('launches.index');
Route::get('/launches/{slug}', [LaunchController::class, 'show'])->name('launches.show');
Route::get('/badges/{launch}.svg', [LaunchBadgeController::class, 'show'])->name('badges.show');

Route::middleware(['auth', 'throttle:vote'])->group(function () {
    Route::post('/launches/{slug}/vote', [LaunchVoteController::class, 'store'])->name('launches.vote');
    Route::delete('/launches/{slug}/vote', [LaunchVoteController::class, 'destroy'])->name('launches.unvote');
});

Route::middleware(['auth', 'verified', 'throttle:review'])->group(function () {
    Route::post('/launches/{slug}/comments', [LaunchCommentController::class, 'store'])->name('launch-comments.store');
    Route::delete('/launch-comments/{comment}', [LaunchCommentController::class, 'destroy'])->name('launch-comments.destroy');
    Route::post('/launch-comments/{comment}/like', [LaunchCommentController::class, 'like'])->name('launch-comments.like');
    Route::delete('/launch-comments/{comment}/like', [LaunchCommentController::class, 'unlike'])->name('launch-comments.unlike');
    Route::post('/launch-comments/{comment}/report', [LaunchCommentController::class, 'report'])->name('launch-comments.report');
});

Route::middleware(['auth', 'verified'])->prefix('owner/launches')->name('owner.launches.')->group(function () {
    Route::get('/', [Owner\LaunchController::class, 'index'])->name('index');
    Route::get('/create', [Owner\LaunchController::class, 'create'])->name('create');
    Route::get('/{launch}/edit', [Owner\LaunchController::class, 'edit'])->name('edit');
    Route::middleware('throttle:launch-write')->group(function () {
        Route::post('/', [Owner\LaunchController::class, 'store'])->name('store');
        Route::put('/{launch}', [Owner\LaunchController::class, 'update'])->name('update');
        Route::delete('/{launch}', [Owner\LaunchController::class, 'destroy'])->name('destroy');
    });
});

// Product ownership claiming & domain verification (Task 19) + Owner dashboard, editing, analytics (Task 20).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/products/{slug}/claim', [Owner\ClaimController::class, 'show'])->name('owner.claim.show');
    Route::get('/owner', [Owner\DashboardController::class, 'overview'])->name('owner.overview');
    Route::get('/owner/products', [Owner\DashboardController::class, 'products'])->name('owner.products');
    Route::get('/owner/analytics', [Owner\DashboardController::class, 'analytics'])->name('owner.analytics');
    Route::get('/owner/reviews', [Owner\DashboardController::class, 'reviews'])->name('owner.reviews');
    Route::get('/owner/updates', [Owner\DashboardController::class, 'updates'])->name('owner.updates');
    Route::get('/owner/team', [Owner\DashboardController::class, 'team'])->name('owner.team');
    Route::get('/owner/settings', [Owner\DashboardController::class, 'settings'])->name('owner.settings');
    Route::get('/owner/uptime', [Owner\GrowthToolsController::class, 'uptime'])->name('owner.uptime');
    Route::get('/owner/widgets', [Owner\GrowthToolsController::class, 'widgets'])->name('owner.widgets');
    Route::get('/owner/social-proof', [Owner\SocialProofController::class, 'index'])->name('owner.social-proof');
    Route::get('/owner/seo', [Owner\SeoController::class, 'index'])->name('owner.seo');
    // Client billing: always viewable (shows "everything unlocked" while monetization is off); purchases need it on.
    Route::get('/dashboard/billing', [App\Http\Controllers\Dashboard\BillingController::class, 'index'])->name('dashboard.billing');
    Route::middleware('throttle:dashboard-write')->group(function () {
        Route::post('/dashboard/billing/checkout', [App\Http\Controllers\Dashboard\BillingController::class, 'checkout'])->name('dashboard.billing.checkout');
        Route::post('/dashboard/billing/portal', [App\Http\Controllers\Dashboard\BillingController::class, 'portal'])->name('dashboard.billing.portal');
        Route::post('/dashboard/billing/subscriptions/{subscription}/cancel', [App\Http\Controllers\Dashboard\BillingController::class, 'cancel'])->name('dashboard.billing.cancel');
        Route::post('/dashboard/billing/subscriptions/{subscription}/resume', [App\Http\Controllers\Dashboard\BillingController::class, 'resume'])->name('dashboard.billing.resume');
        Route::post('/owner/products/{product}/social-proof', [Owner\SocialProofController::class, 'enable'])->name('owner.social-proof.enable');
        Route::put('/owner/products/{product}/social-proof', [Owner\SocialProofController::class, 'update'])->name('owner.social-proof.update');
        Route::delete('/owner/products/{product}/social-proof', [Owner\SocialProofController::class, 'disable'])->name('owner.social-proof.disable');
        Route::post('/owner/products/{product}/seo-monitor', [Owner\SeoController::class, 'enableMonitor'])->name('owner.seo.monitor.enable');
        Route::delete('/owner/products/{product}/seo-monitor', [Owner\SeoController::class, 'disableMonitor'])->name('owner.seo.monitor.disable');
    });
    Route::post('/owner/products/{product}/seo-audit', [Owner\SeoController::class, 'audit'])->middleware('throttle:seo-audit')->name('owner.seo.audit');
    // Sponsored placements: always viewable (shows "not on sale yet" while monetization is off); checkout checks it.
    Route::get('/owner/billing', [BillingController::class, 'index'])->name('owner.billing');
    Route::post('/owner/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:dashboard-write')->name('owner.billing.checkout');
    Route::middleware('throttle:dashboard-write')->group(function () {
        Route::post('/products/{slug}/claim', [Owner\ClaimController::class, 'store'])->name('owner.claim.store');
        Route::post('/owner/claims/{claim}/verify', [Owner\ClaimController::class, 'verify'])->name('owner.claim.verify');
        Route::put('/owner/products/{product}', [Owner\DashboardController::class, 'updateProduct'])->name('owner.products.update');
        Route::post('/owner/products/{product}/assets/{slot}', [Owner\DashboardController::class, 'uploadAsset'])
            ->whereIn('slot', ['logo', 'screenshot', 'gallery'])
            ->name('owner.products.assets.upload');
        Route::delete('/owner/products/{product}/images/{image}', [Owner\DashboardController::class, 'destroyImage'])
            ->name('owner.products.images.destroy');
        Route::post('/owner/products/{product}/updates', [Owner\DashboardController::class, 'storeUpdate'])->name('owner.updates.store');
        Route::post('/owner/products/{product}/uptime', [Owner\GrowthToolsController::class, 'enableUptime'])->name('owner.uptime.enable');
        Route::delete('/owner/products/{product}/uptime', [Owner\GrowthToolsController::class, 'disableUptime'])->name('owner.uptime.disable');
        Route::delete('/owner/updates/{update}', [Owner\DashboardController::class, 'destroyUpdate'])->name('owner.updates.destroy');
    });
});

Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:search')->name('search');
Route::post('/search/ai', [SearchController::class, 'aiSearch'])->middleware('throttle:ai-search')->name('search.ai');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:search-suggest')->name('search.suggest');
Route::middleware(['auth', 'throttle:search-recent'])->group(function () {
    Route::get('/search/recent', [SearchController::class, 'recent'])->name('search.recent');
    Route::delete('/search/recent', [SearchController::class, 'clearRecent'])->name('search.recent.clear');
});

Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.subscribe');
// GET only shows a confirmation page (scanners/prefetchers must not change state); POST performs the change.
Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'showConfirm'])->name('newsletter.confirm.show');
Route::post('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->middleware('throttle:20,1')->name('newsletter.confirm');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'showUnsubscribe'])->name('newsletter.unsubscribe.show');
// CSRF-exempt (bootstrap/app.php) for RFC 8058 List-Unsubscribe-Post; the 64-char token is the credential.
Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('newsletter.unsubscribe');

Route::get('/dashboard', Dashboard\OverviewController::class)->middleware(['auth', 'verified'])->name('dashboard');

// Public profiles. Reading is public; what a profile shows depends on its privacy switch (UserProfileController).
Route::get('/u/{username}', [UserProfileController::class, 'show'])->name('users.show');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Submission flow: requires a signed-in user with a verified email address.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/submit', [SubmissionController::class, 'create'])->name('submit.create');
    Route::post('/submit/analyze', [SubmissionController::class, 'analyze'])->middleware('throttle:analyze-guest')->name('submit.analyze');
});
Route::post('/submit', [SubmissionController::class, 'store'])
    ->middleware(['auth', 'verified', 'can:products.submit', 'throttle:submit'])
    ->name('submit');
Route::post('/submit/manual', [SubmissionController::class, 'storeManual'])
    ->middleware(['auth', 'verified', 'can:products.submit', 'throttle:submit'])
    ->name('submit.manual');
Route::middleware('auth')->prefix('submissions/{submission}')->name('submissions.')->group(function () {
    Route::get('/', [SubmissionController::class, 'show'])->name('show');
    Route::get('/progress', [SubmissionController::class, 'progress'])->name('progress');
    Route::get('/status', [SubmissionController::class, 'status'])->middleware('throttle:submission-status')->name('status');
    Route::post('/retry', [SubmissionController::class, 'retry'])->middleware(['verified', 'throttle:submission-retry'])->name('retry');
    Route::post('/manual', [SubmissionController::class, 'manual'])->middleware(['verified', 'throttle:submission-write'])->name('manual');
    Route::post('/cancel', [SubmissionController::class, 'cancel'])->middleware('throttle:submission-write')->name('cancel');

    Route::get('/preview', [SubmissionPreviewController::class, 'show'])->name('preview');
    Route::post('/submit', [SubmissionPreviewController::class, 'submit'])->middleware(['verified', 'throttle:submission-write'])->name('submit');
    Route::get('/assets/{slot}', [SubmissionPreviewController::class, 'asset'])->where('slot', 'logo|screenshot|thumb|gallery-\d+')->name('assets.show');
    Route::post('/assets/{slot}', [SubmissionPreviewController::class, 'upload'])->whereIn('slot', ['logo', 'screenshot', 'gallery'])->middleware(['verified', 'throttle:submission-upload'])->name('assets.upload');
    Route::delete('/assets/gallery/{index}', [SubmissionPreviewController::class, 'deleteGallery'])->whereNumber('index')->middleware(['verified', 'throttle:submission-upload'])->name('assets.gallery.delete');
});

Route::middleware(['auth', 'verified', 'role:admin,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/settings', Admin\SettingsController::class)->name('settings');
    Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/logo', [Admin\SettingsController::class, 'uploadLogo'])->name('settings.logo.upload');
    Route::delete('/settings/logo', [Admin\SettingsController::class, 'removeLogo'])->name('settings.logo.remove');
    Route::post('/settings/smtp/test', [Admin\SettingsController::class, 'testSmtp'])->name('settings.smtp.test');
    Route::post('/settings/ai/test', [Admin\SettingsController::class, 'testAi'])->name('settings.ai.test');
    Route::post('/settings/screenshot/test', [Admin\SettingsController::class, 'testScreenshot'])->name('settings.screenshot.test');
    Route::post('/settings/sitemap/regenerate', [Admin\SettingsController::class, 'regenerateSitemap'])->name('settings.sitemap.regenerate');
    Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}/role', [Admin\UserController::class, 'updateRole'])->name('users.role');
    Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
    Route::get('/extraction-jobs', [Admin\ExtractionJobController::class, 'index'])->name('extraction-jobs.index');
    Route::post('/extraction-jobs/{job}/retry', [Admin\ExtractionJobController::class, 'retry'])->name('extraction-jobs.retry');
    Route::get('/analytics', [Admin\AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/audit-logs', [Admin\AuditLogController::class, 'index'])->name('audit-logs');

    // Admin-only product operations (Moderators get 403: see docs/ADMIN.md).
    Route::get('/products/lookup', [Admin\ProductController::class, 'lookup'])->name('products.lookup');
    Route::get('/products/create', [Admin\ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [Admin\ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [Admin\ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [Admin\ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}/assets/{slot}', [Admin\ProductController::class, 'uploadAsset'])
        ->whereIn('slot', ['logo', 'screenshot', 'gallery'])
        ->name('products.assets.upload');
    Route::delete('/products/{product}/images/{image}', [Admin\ProductController::class, 'destroyImage'])
        ->name('products.images.destroy');
    Route::post('/products/{product}/feature', [Admin\ProductController::class, 'feature'])->name('products.feature');
    Route::delete('/products/{product}/feature', [Admin\ProductController::class, 'unfeature'])->name('products.unfeature');
    Route::post('/products/{product}/merge', [Admin\ProductController::class, 'merge'])->name('products.merge');
    Route::post('/products/{product}/alternatives', [AlternativesController::class, 'pin'])->name('products.alternatives.pin');
    Route::delete('/products/{product}/alternatives/{alternative}', [AlternativesController::class, 'unpin'])->name('products.alternatives.unpin');

    // Billing history stays visible to admins even while monetization is switched off.
    Route::get('/featured', [Admin\BillingController::class, 'featured'])->name('featured');
    Route::get('/payments', [Admin\BillingController::class, 'payments'])->name('payments');

    Route::get('/categories', [Admin\CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [Admin\CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [Admin\CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [Admin\CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::post('/categories/{category}/move', [Admin\CategoryController::class, 'move'])->name('categories.move');

    Route::get('/tags', [Admin\TagController::class, 'index'])->name('tags.index');
    Route::post('/tags', [Admin\TagController::class, 'store'])->name('tags.store');
    Route::put('/tags/{tag}', [Admin\TagController::class, 'update'])->name('tags.update');
    Route::delete('/tags/{tag}', [Admin\TagController::class, 'destroy'])->name('tags.destroy');

    // CMS Page Management & SEO
    Route::get('/pages', [Admin\PageController::class, 'index'])->name('pages.index');
    Route::get('/pages/create', [Admin\PageController::class, 'create'])->name('pages.create');
    Route::post('/pages', [Admin\PageController::class, 'store'])->name('pages.store');
    Route::get('/pages/{page}/edit', [Admin\PageController::class, 'edit'])->name('pages.edit');
    Route::put('/pages/{page}', [Admin\PageController::class, 'update'])->name('pages.update');
    Route::delete('/pages/{page}', [Admin\PageController::class, 'destroy'])->name('pages.destroy');

    // Public footer navigation (columns, links, blurb, copyright).
    Route::get('/footer', [Admin\FooterController::class, 'edit'])->name('footer.edit');
    Route::put('/footer', [Admin\FooterController::class, 'update'])->name('footer.update');
    Route::delete('/footer', [Admin\FooterController::class, 'reset'])->name('footer.reset');

    // Blog Management, SEO & AI Auto-Blog
    Route::get('/blog', [Admin\BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/create', [Admin\BlogController::class, 'create'])->name('blog.create');
    Route::post('/blog', [Admin\BlogController::class, 'store'])->name('blog.store');
    Route::post('/blog/bulk', [Admin\BlogController::class, 'bulk'])->name('blog.bulk');
    Route::post('/blog/upload-image', [Admin\BlogController::class, 'uploadImage'])->name('blog.upload-image');
    // AI blog automation (docs/BLOG_AUTOMATION.md). Settings, API keys and the on/off switch: Super Admin only.
    Route::prefix('blog')->name('blog.')->group(function () {
        Route::get('/automation', [Admin\BlogAutomationController::class, 'dashboard'])->name('automation');
        Route::get('/runs', [Admin\BlogAutomationController::class, 'runs'])->name('runs');
        Route::get('/runs/{run}', [Admin\BlogAutomationController::class, 'run'])->whereNumber('run')->name('runs.show');
        Route::middleware('role:super_admin')->group(function () {
            Route::get('/settings', [Admin\BlogAutomationController::class, 'settings'])->name('settings');
            Route::put('/settings', [Admin\BlogAutomationController::class, 'updateSettings'])->name('settings.update');
            Route::put('/automation/toggle', [Admin\BlogAutomationController::class, 'toggle'])->name('automation.toggle');
        });
        Route::get('/calendar', [Admin\BlogCalendarController::class, 'index'])->name('calendar');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/generate', [Admin\BlogCalendarController::class, 'generate'])->name('generate');
            Route::post('/schedules/{schedule}/start', [Admin\BlogCalendarController::class, 'start'])->name('schedules.start');
            Route::post('/topics/discover', [Admin\BlogAutomationController::class, 'discover'])->name('topics.discover');
            Route::post('/{post}/sections', [Admin\BlogController::class, 'regenerateSection'])->whereNumber('post')->name('sections');
        });
        Route::put('/schedules/{schedule}', [Admin\BlogCalendarController::class, 'update'])->name('schedules.update');
        Route::delete('/schedules/{schedule}', [Admin\BlogCalendarController::class, 'cancel'])->name('schedules.cancel');
        Route::get('/topics', [Admin\BlogTopicController::class, 'index'])->name('topics');
        Route::post('/topics', [Admin\BlogTopicController::class, 'store'])->name('topics.store');
        Route::put('/topics/{topic}', [Admin\BlogTopicController::class, 'update'])->name('topics.update');
        Route::delete('/topics/{topic}', [Admin\BlogTopicController::class, 'destroy'])->name('topics.destroy');
        Route::get('/taxonomy', [Admin\BlogTaxonomyController::class, 'index'])->name('taxonomy');
        Route::post('/taxonomy/{type}', [Admin\BlogTaxonomyController::class, 'store'])->whereIn('type', ['category', 'tag'])->name('taxonomy.store');
        Route::put('/taxonomy/{type}/{id}', [Admin\BlogTaxonomyController::class, 'update'])->whereIn('type', ['category', 'tag'])->whereNumber('id')->name('taxonomy.update');
        Route::delete('/taxonomy/{type}/{id}', [Admin\BlogTaxonomyController::class, 'destroy'])->whereIn('type', ['category', 'tag'])->whereNumber('id')->name('taxonomy.destroy');
        Route::post('/{post}/approve', [Admin\BlogController::class, 'approve'])->whereNumber('post')->name('approve');
    });
    Route::get('/blog/{post}/edit', [Admin\BlogController::class, 'edit'])->name('blog.edit');
    Route::put('/blog/{post}', [Admin\BlogController::class, 'update'])->name('blog.update');
    Route::delete('/blog/{post}', [Admin\BlogController::class, 'destroy'])->name('blog.destroy');

    // Admin Forum Management (Categories, Spam Flags & Forum Settings)
    Route::get('/forum', [Admin\ForumController::class, 'index'])->name('forum.index');
    Route::post('/forum/topics', [Admin\ForumController::class, 'storeTopic'])->name('forum.topics.store');
    Route::put('/forum/topics/{topic}', [Admin\ForumController::class, 'updateTopic'])->name('forum.topics.update');
    Route::delete('/forum/topics/{topic}', [Admin\ForumController::class, 'destroyTopic'])->name('forum.topics.destroy');
    Route::post('/forum/flags/{flag}/resolve', [Admin\ForumController::class, 'resolveFlag'])->name('forum.flags.resolve');
    Route::put('/forum/settings', [Admin\ForumController::class, 'updateSettings'])->name('forum.settings.update');
    // Automatic threads carry the name of the Super Admin who switches them on.
    Route::middleware('role:super_admin')->prefix('forum/automation')->group(function () {
        Route::get('/', [Admin\ForumAutomationController::class, 'show'])->name('forum.automation');
        Route::put('/', [Admin\ForumAutomationController::class, 'update'])->name('forum.automation.update');
        Route::put('/toggle', [Admin\ForumAutomationController::class, 'toggle'])->name('forum.automation.toggle');
        Route::post('/post', [Admin\ForumAutomationController::class, 'post'])->middleware('throttle:10,1')->name('forum.automation.post');
    });

    // Newsletter sponsorship inquiries (contact details of prospective sponsors: admins only).
    Route::get('/sponsorship-inquiries', [Admin\SponsorshipInquiryController::class, 'index'])->name('sponsorship-inquiries.index');
    Route::patch('/sponsorship-inquiries/{inquiry}', [Admin\SponsorshipInquiryController::class, 'update'])->name('sponsorship-inquiries.update');
});

// Search engines: announcing new pages to Bing and Google (docs/SEARCH_ENGINES.md). Super admins only.
Route::middleware(['auth', 'verified', 'role:super_admin'])->prefix('admin/search-engines')->name('admin.search-engines.')->group(function () {
    Route::get('/', [Admin\SearchEngineController::class, 'show'])->name('show');
    Route::put('/', [Admin\SearchEngineController::class, 'update'])->name('update');
    Route::post('/submit', [Admin\SearchEngineController::class, 'submit'])->middleware('throttle:10,1')->name('submit');
    Route::get('/key-file', [Admin\SearchEngineController::class, 'keyFile'])->name('key-file');
    Route::post('/key', [Admin\SearchEngineController::class, 'newKey'])->name('key');
    Route::delete('/google', [Admin\SearchEngineController::class, 'forgetGoogle'])->name('google.forget');
});

// Moderators may list products and approve/reject/suspend/unsuspend (the policy is the inner guard).
// Plans & pricing: super admins only (prices, plan features, sponsored placement offers).
Route::middleware(['auth', 'verified', 'role:super_admin'])->prefix('admin/billing/plans')->name('admin.billing.plans.')->group(function () {
    Route::get('/', [Admin\BillingPlanController::class, 'index'])->name('index');
    Route::get('/create', [Admin\BillingPlanController::class, 'create'])->name('create');
    Route::post('/', [Admin\BillingPlanController::class, 'store'])->name('store');
    Route::get('/{plan}/edit', [Admin\BillingPlanController::class, 'edit'])->name('edit');
    Route::put('/{plan}', [Admin\BillingPlanController::class, 'update'])->name('update');
    Route::post('/{plan}/toggle', [Admin\BillingPlanController::class, 'toggle'])->name('toggle');
    Route::delete('/{plan}', [Admin\BillingPlanController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth', 'verified', 'role:moderator,admin,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/products', [Admin\ProductController::class, 'index'])->name('products.index');
    Route::post('/products/{product}/approve', [Admin\ProductController::class, 'approve'])->name('products.approve');
    Route::post('/products/{product}/reject', [Admin\ProductController::class, 'reject'])->name('products.reject');
    Route::post('/products/{product}/suspend', [Admin\ProductController::class, 'suspend'])->name('products.suspend');
    Route::post('/products/{product}/unsuspend', [Admin\ProductController::class, 'unsuspend'])->name('products.unsuspend');
    Route::post('/reviews/{review}/hide', [Admin\ReviewController::class, 'hide'])->name('reviews.hide');
    Route::post('/reviews/{review}/unhide', [Admin\ReviewController::class, 'unhide'])->name('reviews.unhide');
    Route::get('/reviews', [Admin\ReviewModerationController::class, 'index'])->name('reviews.index');
    Route::get('/launches', [Admin\LaunchModerationController::class, 'index'])->name('launches.index');
    Route::post('/launches/{launch}/approve', [Admin\LaunchModerationController::class, 'approve'])->name('launches.approve');
    Route::post('/launches/{launch}/reject', [Admin\LaunchModerationController::class, 'reject'])->name('launches.reject');

    Route::get('/submissions', [Admin\SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/submissions/{submission}', [Admin\SubmissionController::class, 'show'])->name('submissions.show');
    Route::post('/submissions/{submission}/approve', [Admin\SubmissionController::class, 'approve'])->middleware('throttle:submission-review')->name('submissions.approve');
    Route::post('/submissions/{submission}/reject', [Admin\SubmissionController::class, 'reject'])->middleware('throttle:submission-review')->name('submissions.reject');
});

Route::middleware(['auth', 'verified'])->prefix('dashboard')->group(function () {
    Route::get('/submissions', [SubmissionController::class, 'mine'])->name('dashboard.submissions');
    Route::get('/reviews', [Dashboard\ReviewsController::class, 'index'])->name('dashboard.reviews');
    Route::get('/bookmarks', [Dashboard\BookmarksController::class, 'index'])->name('dashboard.bookmarks');
    Route::get('/notifications', [Dashboard\NotificationsController::class, 'index'])->name('dashboard.notifications');
    Route::middleware('throttle:dashboard-write')->group(function () {
        Route::post('/notifications/read', [Dashboard\NotificationsController::class, 'readAll'])->name('dashboard.notifications.read-all');
        Route::post('/notifications/{id}/read', [Dashboard\NotificationsController::class, 'read'])->name('dashboard.notifications.read');
        Route::put('/settings/profile', [Dashboard\SettingsController::class, 'updateProfile'])->name('dashboard.settings.profile');
        Route::put('/settings/notifications', [Dashboard\SettingsController::class, 'updateNotifications'])->name('dashboard.settings.notifications');
    });
});

// Settings: same page as /profile (account, password, deletion), also reachable for users who have not verified their email.
Route::middleware('auth')->get('/dashboard/settings', [ProfileController::class, 'edit'])->name('dashboard.settings');

Route::get('/moderation', Admin\ModerationController::class)
    ->middleware(['auth', 'verified', 'role:moderator,admin,super_admin'])
    ->name('moderation.index');

// Stripe webhook (CSRF-exempt in bootstrap/app.php, verified by Stripe-Signature, 404 when monetization is disabled).
Route::post('/webhooks/stripe', StripeWebhookController::class)->middleware('monetization')->name('webhooks.stripe');

Route::middleware(['guest', 'throttle:oauth'])->group(function () {
    Route::get('/auth/{provider}/redirect', [\App\Http\Controllers\Auth\OAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'github'])
        ->name('oauth.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\OAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'github'])
        ->name('oauth.callback');
});

require __DIR__.'/auth.php';
