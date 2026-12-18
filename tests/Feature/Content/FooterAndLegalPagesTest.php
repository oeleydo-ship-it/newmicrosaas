<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\FooterNavigation;
use Inertia\Testing\AssertableInertia as Assert;

it('seeds editable about, privacy and terms pages that the public URLs render', function () {
    foreach (['about', 'privacy', 'terms'] as $slug) {
        expect(Page::query()->published()->where('slug', $slug)->exists())->toBeTrue();
    }

    $page = Page::query()->where('slug', 'privacy')->firstOrFail();
    $page->update(['content' => 'Edited privacy text.']);

    $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Cms/Show')
        ->where('page.id', $page->id)
        ->where('page.content', 'Edited privacy text.'));
});

it('shows the default footer until an admin saves one', function () {
    $admin = roleUser('admin', ['email_verified_at' => now()]);

    $this->actingAs($admin)->get('/admin/footer')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Admin/Footer')
        ->where('customised', false)
        ->where('footer.columns.4.title', 'Legal'));
});

it('lets an admin save, then reset, a custom footer that is shared with public pages', function () {
    $admin = roleUser('admin', ['email_verified_at' => now()]);

    $this->actingAs($admin)->put('/admin/footer', [
        'columns' => [
            ['title' => 'Company', 'links' => [
                ['label' => 'About us', 'href' => '/about', 'new_tab' => false],
                ['label' => 'Twitter', 'href' => 'https://x.com/example', 'new_tab' => true],
            ]],
        ],
        'tagline' => 'Hand-picked SaaS.',
        'copyright' => '© {year} {site}',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $this->get('/about')->assertInertia(fn (Assert $p) => $p
        ->where('settings.footer_navigation.columns.0.links.1.href', 'https://x.com/example')
        ->where('settings.footer_navigation.tagline', 'Hand-picked SaaS.'));

    $this->actingAs($admin)->delete('/admin/footer')->assertRedirect();
    expect(app(Settings::class)->get(FooterNavigation::SETTING))->toBeNull();
});

it('rejects unsafe footer link targets', function (string $href) {
    $admin = roleUser('admin', ['email_verified_at' => now()]);

    $this->actingAs($admin)->put('/admin/footer', [
        'columns' => [['title' => 'X', 'links' => [['label' => 'Bad', 'href' => $href, 'new_tab' => false]]]],
    ])->assertSessionHasErrors('columns.0.links.0.href');
})->with(['javascript:alert(1)', '//evil.example', 'data:text/html,hi', 'about']);

it('does not let non-admins edit the footer', function () {
    $user = roleUser('user', ['email_verified_at' => now()]);

    $this->actingAs($user)->get('/admin/footer')->assertForbidden();
    $this->actingAs($user)->put('/admin/footer', ['columns' => []])->assertForbidden();
});
