<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Services\Monetization;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\SocialProof\Features;
use Inertia\Inertia;
use Inertia\Response;

/** Public /pricing: owner plans (what each unlocks) and sponsored placements, from Admin → Plans & pricing. */
class PricingController extends Controller
{
    public function __invoke(PlanFeatures $features): Response
    {
        $present = fn (array $p) => [
            'key' => $p['key'],
            'name' => $p['name'],
            'tagline' => $p['tagline'],
            'amount_minor' => $p['amount_minor'],
            'amount_formatted' => Monetization::formatMinor($p['amount_minor'], $p['currency']),
            'interval' => $p['interval'],
            'duration_days' => $p['duration_days'],
            'slot' => $p['slot'],
            'popular' => $p['popular'],
        ];

        $owner = [$present(PlanCatalog::free()) + ['features' => $features->describe('free')]];
        foreach (PlanCatalog::subscriptionPlans() as $key => $plan) {
            $owner[] = $present($plan) + ['features' => $features->describe($key)];
        }

        return Inertia::render('Pricing', [
            'plans' => $owner,
            'sponsored' => array_values(array_map($present, PlanCatalog::sponsoredPlans())),
            'feature_catalog' => Features::ALL,
            'monetization_enabled' => Monetization::isEnabled(),
        ]);
    }
}
