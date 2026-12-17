<?php

it('renders homepage SEO title, meta description, verification tags, analytics, custom scripts, and JSON-LD schema', function () {
    $superAdmin = roleUser('super_admin');

    $this->actingAs($superAdmin)
        ->put('/admin/settings', [
            'seo_home_title' => 'NewMicroSaaS — Curated Micro-SaaS & AI Launches',
            'seo_home_description' => 'Find the best indie micro-SaaS products, daily launches, deals, and alternatives.',
            'seo_google_site_verification' => 'google-verify-token-123',
            'seo_bing_site_verification' => 'bing-verify-token-456',
            'seo_google_analytics_id' => 'G-TEST123456',
            'seo_google_tag_manager_id' => 'GTM-TEST789',
            'seo_bing_uet_tag_id' => '987654321',
            'seo_clarity_id' => 'clarityabc1',
            'seo_custom_head_scripts' => '<script defer data-domain="newmicrosaas.com" src="https://plausible.io/js/script.js"></script>',
            'seo_custom_body_scripts' => '<!-- custom-footer-analytics -->',
            'seo_robots_txt' => "User-agent: *\nAllow: /\nDisallow: /private-area",
        ])
        ->assertRedirect();

    $response = $this->get('/')->assertOk();

    $response->assertSee('NewMicroSaaS — Curated Micro-SaaS &amp; AI Launches', false)
        ->assertSee('Find the best indie micro-SaaS products, daily launches, deals, and alternatives.', false)
        ->assertSee('<meta name="google-site-verification" content="google-verify-token-123">', false)
        ->assertSee('<meta name="msvalidate.01" content="bing-verify-token-456">', false)
        ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-TEST123456', false)
        ->assertSee('GTM-TEST789', false)
        ->assertSee('bat.bing.com/bat.js', false)
        ->assertSee('987654321', false)
        ->assertSee('clarity.ms/tag/', false)
        ->assertSee('https://plausible.io/js/script.js', false)
        ->assertSee('<!-- custom-footer-analytics -->', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('"@type":"Organization"', false)
        ->assertSee('"@type":"WebSite"', false)
        ->assertSee('"@type":"SearchAction"', false);

    // Custom robots.txt includes custom rule + auto-appended Sitemap URL
    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Disallow: /private-area', false)
        ->assertSee('Sitemap: '.url('/sitemap.xml'), false);

    // Regenerate sitemap & verify XML index + static chunk
    $this->actingAs($superAdmin)
        ->post('/admin/settings/sitemap/regenerate')
        ->assertRedirect();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee('<sitemapindex', false)
        ->assertSee('/sitemaps/static-1.xml', false);

    $this->get('/sitemaps/static-1.xml')
        ->assertOk()
        ->assertSee(url('/deals'), false)
        ->assertSee(url('/forum'), false)
        ->assertSee(url('/alternatives'), false);
});

it('forbids non-super-admins from injecting custom external scripts', function () {
    $admin = roleUser('admin');

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'seo_custom_head_scripts' => '<script>alert(1)</script>',
        ])
        ->assertForbidden();
});
