<?php

use Inertia\Testing\AssertableInertia as Assert;

it('renders every primary nav and footer page without dead links', function () {
    $pages = [
        '/discover' => 'Products/Index',
        '/launches' => 'Launches/Index',
        '/categories' => 'Categories/Index',
        '/alternatives' => 'Products/AlternativesIndex',
        '/collections' => 'Collections/Index',
        '/compare' => 'Compare/Index',
        '/about' => 'Cms/Show', // editable pages, like privacy and terms
        '/contact' => 'Static/Contact',
        '/privacy' => 'Cms/Show',
        '/terms' => 'Cms/Show',
    ];

    foreach ($pages as $uri => $component) {
        $this->get($uri)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
    }
});

it('validates and accepts contact form submissions', function () {
    $this->post('/contact', [
        'name' => 'Jane Maker',
        'email' => 'jane@acme.example',
        'subject' => 'Listing question',
        'message' => 'Hello, I have a question about claiming my product listing.',
    ])->assertRedirect()->assertSessionHas('toast');

    $this->post('/contact', ['name' => 'A', 'email' => 'not-an-email', 'subject' => '', 'message' => 'short'])
        ->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
});
