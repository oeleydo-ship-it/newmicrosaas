<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Actions\FinalizeDailyRanking;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Services\LaunchSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('returns SVG only for finalized awards and 404 before finalization or outside top 5', function () {
    $date = LaunchSettings::today()->toDateString();
    $launches = [];

    for ($i = 1; $i <= 6; $i++) {
        $owner = User::factory()->create();
        $product = Product::factory()->published()->create([
            'owner_id' => $owner->id,
            'name' => $i === 1 ? 'Acme <AI> & Co' : "Product {$i}",
        ]);
        $l = app(ScheduleLaunch::class)->handle($owner, $product, [
            'launch_date' => $date,
            'tagline' => "Launch {$i}",
        ]);
        $l->forceFill(['status' => LaunchStatus::Live, 'activated_at' => $l->scheduled_at])->save();
        $launches[$i] = $l->fresh();

        // Give descending votes so order is deterministic.
        for ($v = 0; $v < (7 - $i); $v++) {
            DB::table('launch_votes')->insert([
                'launch_id' => $l->id,
                'user_id' => User::factory()->create()->id,
                'created_at' => $l->scheduled_at->addHour(),
            ]);
        }
    }

    // Before finalization -> 404.
    $this->get("/badges/{$launches[1]->id}.svg")->assertNotFound();

    // Finalize.
    app(FinalizeDailyRanking::class)->handle(CarbonImmutable::parse($date, LaunchSettings::timezone()));

    // #1 Product of the Day -> 200 image/svg+xml with escaped product name.
    $res1 = $this->get("/badges/{$launches[1]->id}.svg")->assertOk();
    expect($res1->headers->get('Content-Type'))->toContain('image/svg+xml')
        ->and($res1->getContent())->toContain('#1 Product of the Day')
        ->and($res1->getContent())->toContain('Acme &lt;AI&gt; &amp; Co')
        ->and($res1->getContent())->not->toContain('<AI>');

    // #5 Top 5 -> 200 SVG.
    $res5 = $this->get("/badges/{$launches[5]->slug}.svg")->assertOk();
    expect($res5->getContent())->toContain('#5 Top 5 of the Day');

    // #6 (no badge) -> 404.
    $this->get("/badges/{$launches[6]->id}.svg")->assertNotFound();
});
