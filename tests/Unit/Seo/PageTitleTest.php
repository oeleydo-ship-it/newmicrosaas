<?php

use App\Support\Seo\PageTitle;
use App\Support\Seo\SeoMeta;
use Tests\TestCase;

uses(TestCase::class);

it('shortens at a clause or word boundary and never leaves a dangling word or comma', function (string $in, string $out) {
    expect(PageTitle::fit($in))->toBe($out)->and(mb_strlen($out))->toBeLessThanOrEqual(PageTitle::MAX);
})->with([
    'short text is untouched' => ['Pricing', 'Pricing'],
    'exactly 60 characters' => [str_repeat('abcde ', 9).'abcdef', str_repeat('abcde ', 9).'abcdef'],
    'clause boundary' => [
        'GPT-6.3 Astra Is Out: Native Audio/Video, 24-Hour Persistent Mode & What It Means for Builders',
        'GPT-6.3 Astra Is Out: Native Audio/Video',
    ],
    'word boundary without the trailing joining word' => [
        'Should micro SaaS founders monetize from day one or focus on the free users first',
        'Should micro SaaS founders monetize from day one or focus…',
    ],
    'cut-off bracket' => [
        'Everything you need to launch quickly today (with a checklist and templates)',
        'Everything you need to launch quickly today',
    ],
    'one endless word' => [str_repeat('x', 90), str_repeat('x', 59).'…'],
    'accents count as one character' => [str_repeat('é', 60), str_repeat('é', 60)],
]);

it('adds real detail to a short name', function () {
    expect(PageTitle::describe('Willow', 'AI voice dictation that turns natural speech into clean text in any app.'))
        ->toBe('Willow — AI voice dictation that turns natural speech…')
        ->and(PageTitle::describe('Willow', null))->toBe('Willow')
        // The detail already starts with the name.
        ->and(PageTitle::describe('Slack', 'Slack is where work happens'))->toBe('Slack is where work happens')
        ->and(PageTitle::describe('A product name that is long enough to fill the title by itself', 'Tagline'))
        ->toBe('A product name that is long enough to fill the title…');
});

it('extends a title only when it stays too short with the site name', function () {
    config(['app.name' => 'NewMicroSaaS']);
    expect(PageTitle::extend('hi', 'General discussion'))->toBe('hi — General discussion')
        ->and(PageTitle::extend('How do you price an agency tool', 'General discussion'))->toBe('How do you price an agency tool');
});

it('adds the site name only while the title stays within 60 characters', function () {
    expect(SeoMeta::withSiteName(str_repeat('a', 45), 'NewMicroSaaS'))->toBe(str_repeat('a', 45).' — NewMicroSaaS')
        ->and(SeoMeta::withSiteName(str_repeat('a', 46), 'NewMicroSaaS'))->toBe(str_repeat('a', 46));
});
