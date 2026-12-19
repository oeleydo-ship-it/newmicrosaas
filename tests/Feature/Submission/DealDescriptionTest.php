<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Support\DealDescription;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use Inertia\Testing\AssertableInertia as Assert;

function dealPayload(array $over = []): array
{
    return array_merge([
        'name' => 'Acme Notes', 'tagline' => 'Notes for teams', 'description' => 'A fast note app.',
        'categories' => [], 'tags' => ['notes'], 'features' => ['Realtime sync'],
        'pricing_model' => 'freemium', 'links' => [], 'alternatives_to' => ['Evernote'],
        'promo_code' => '', 'promo_description' => '30% off the first 3 months',
    ], $over);
}

it('tells the preview page a new listing needs a deal description', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)->get("/submissions/{$s->id}/preview")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('submission.requires_deal', true));
});

it('rejects a new submission without a meaningful deal description', function (?string $value, string $message) {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)
        ->postJson("/submissions/{$s->id}/submit", dealPayload(['promo_description' => $value, 'promo_code' => 'SAVE30']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['promo_description' => $message]);

    expect(Product::count())->toBe(0)->and($s->fresh()->status)->toBe(SubmissionStatus::Ready);
})->with([
    'missing' => [null, DealDescription::REQUIRED_MESSAGE],
    'empty' => ['', DealDescription::REQUIRED_MESSAGE],
    'whitespace only' => ["   \t\n  ", DealDescription::REQUIRED_MESSAGE],
    'only markup' => ['<b> </b><br>', DealDescription::REQUIRED_MESSAGE],
    'too short' => ['10% off', DealDescription::VAGUE_MESSAGE],
    'n/a' => ['N/A', DealDescription::VAGUE_MESSAGE],
    'none padded' => ['   none   ', DealDescription::VAGUE_MESSAGE],
    'no deal yet' => ['No deal yet.', DealDescription::VAGUE_MESSAGE],
    'no discounts currently' => ['no discounts currently', DealDescription::VAGUE_MESSAGE],
    'not applicable' => ['Not applicable', DealDescription::VAGUE_MESSAGE],
    'symbols only' => ['------------', DealDescription::VAGUE_MESSAGE],
    'digits only' => ['1234567890123', DealDescription::VAGUE_MESSAGE],
]);

it('accepts a perk without a promo code and stores it cleaned', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);

    $this->actingAs($owner)
        ->post("/submissions/{$s->id}/submit", dealPayload(['promo_code' => '   ', 'promo_description' => "  Free   extra seat\n for teams <b>forever</b>  "]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $product = Product::sole();
    expect($product->promo_description)->toBe('Free extra seat for teams forever')
        ->and($product->promo_code)->toBeNull()
        ->and($product->status)->toBe(ProductStatus::Pending);
});

it('requires the description in the manual (no AI) flow too', function () {
    $owner = roleUser('user');

    $this->actingAs($owner)->post('/submit/manual', ['url' => 'https://manual-deal.example.com'])->assertRedirect();
    $s = Submission::where('user_id', $owner->id)->latest('id')->firstOrFail();
    $this->actingAs($owner)->get("/submissions/{$s->id}/preview")
        ->assertInertia(fn (Assert $page) => $page->where('submission.requires_deal', true));

    $this->actingAs($owner)->postJson("/submissions/{$s->id}/submit", dealPayload(['promo_description' => ' ']))
        ->assertStatus(422)->assertJsonValidationErrors('promo_description');

    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", dealPayload(['name' => 'Manual Deal App']))->assertRedirect();
    expect(Product::where('name', 'Manual Deal App')->value('promo_description'))->toBe('30% off the first 3 months');
});

it('keeps the description optional when re-editing an already submitted listing', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);
    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", dealPayload())->assertRedirect();
    $s->refresh();
    expect($s->product_id)->not->toBeNull();

    $this->actingAs($owner)->get("/submissions/{$s->id}/preview")
        ->assertInertia(fn (Assert $page) => $page->where('submission.requires_deal', false));

    // Existing listings are not blocked: clearing the deal on a re-edit is allowed.
    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", dealPayload(['promo_description' => '']))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Product::sole()->promo_description)->toBeNull();
});

it('lists approved products with a description on /deals with or without a code, and hides everything else', function () {
    $withCode = Product::factory()->published()->create(['name' => 'Coded Deal', 'promo_code' => 'SAVE30', 'promo_description' => '30% off']);
    $perkOnly = Product::factory()->published()->create(['name' => 'Perk Only', 'promo_code' => null, 'promo_description' => 'Free onboarding call']);
    $legacyCode = Product::factory()->published()->create(['name' => 'Legacy Code', 'promo_code' => 'OLD10', 'promo_description' => null]);
    Product::factory()->published()->create(['name' => 'Blank Deal', 'promo_code' => '  ', 'promo_description' => "  \n "]);
    Product::factory()->published()->create(['name' => 'No Deal', 'promo_code' => null, 'promo_description' => null]);
    foreach ([ProductStatus::Pending, ProductStatus::Draft, ProductStatus::Rejected, ProductStatus::Suspended] as $status) {
        Product::factory()->status($status)->create(['name' => "Hidden {$status->value}", 'promo_description' => 'Secret perk for testers']);
    }
    Product::factory()->published()->create(['name' => 'Trashed Deal', 'promo_description' => 'Gone perk'])->delete();

    $this->get('/deals')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Products/Deals')
        ->has('deals.data', 3)
        ->where('deals.data', fn ($deals) => collect($deals)->pluck('name')->sort()->values()->all() === ['Coded Deal', 'Legacy Code', 'Perk Only'])
        ->where('deals.data', fn ($deals) => collect($deals)->firstWhere('name', 'Perk Only')['promo_code'] === null));
});

it('shows a newly submitted perk on /deals only after approval', function () {
    $owner = roleUser('user');
    $s = readySubmission($owner);
    $this->actingAs($owner)->post("/submissions/{$s->id}/submit", dealPayload(['name' => 'Approval Gate']))->assertRedirect();

    $this->get('/deals')->assertInertia(fn (Assert $page) => $page->has('deals.data', 0));

    $s->refresh();
    $this->actingAs(roleUser('admin'))->post("/admin/submissions/{$s->id}/approve")->assertSessionHasNoErrors();
    expect(Product::sole()->status)->toBe(ProductStatus::Published);

    $this->get('/deals')->assertInertia(fn (Assert $page) => $page
        ->has('deals.data', 1)
        ->where('deals.data.0.name', 'Approval Gate')
        ->where('deals.data.0.promo_description', '30% off the first 3 months'));
});
