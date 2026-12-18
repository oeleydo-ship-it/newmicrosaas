<?php

namespace App\Domain\SocialProof;

/**
 * The 16 social-proof features a maker can switch on for their product's popup widget.
 * Which ones an owner may use comes from their plan (config/monetization.php `social_proof_features`, '*' = all).
 */
final class Features
{
    /** @var array<string, array{label: string, description: string, group: string}> */
    public const ALL = [
        'upvotes' => ['label' => 'Recent upvotes', 'description' => '"Maria K. upvoted Acme 3 minutes ago" popups.', 'group' => 'notifications'],
        'reviews' => ['label' => 'Recent reviews', 'description' => 'New 4- and 5-star reviews with a short quote.', 'group' => 'notifications'],
        'bookmarks' => ['label' => 'Saves', 'description' => '"Someone saved Acme to their list" popups.', 'group' => 'notifications'],
        'live_visitors' => ['label' => 'Live visitor count', 'description' => '"14 people are viewing this site right now".', 'group' => 'notifications'],
        'activity_stats' => ['label' => 'Weekly activity', 'description' => '"38 people upvoted Acme this week".', 'group' => 'notifications'],
        'rating_summary' => ['label' => 'Rating summary', 'description' => '"Rated 4.8/5 from 23 reviews".', 'group' => 'notifications'],
        'custom_messages' => ['label' => 'Custom announcements', 'description' => 'Your own messages with a link, e.g. a launch discount.', 'group' => 'notifications'],
        'uptime_status' => ['label' => 'Uptime status', 'description' => '"All systems operational" from your uptime monitor.', 'group' => 'notifications'],
        'realtime' => ['label' => 'Real-time push', 'description' => 'New activity appears instantly over WebSockets (Reverb), no refresh.', 'group' => 'delivery'],
        'position' => ['label' => 'Position', 'description' => 'Bottom-left, bottom-right, top-left or top-right.', 'group' => 'design'],
        'theme' => ['label' => 'Theme and accent color', 'description' => 'Light, dark or follow the visitor; your brand color.', 'group' => 'design'],
        'timing' => ['label' => 'Timing', 'description' => 'First delay, how long each popup shows, gap and max per visit.', 'group' => 'delivery'],
        'mobile_and_dismiss' => ['label' => 'Mobile and dismiss', 'description' => 'Show or hide on phones; visitors can close popups for the session.', 'group' => 'delivery'],
        'page_targeting' => ['label' => 'Page targeting', 'description' => 'Only show on (or hide from) pages matching paths like /pricing*.', 'group' => 'targeting'],
        'domain_allowlist' => ['label' => 'Domain lock', 'description' => 'The widget only runs on your own domains.', 'group' => 'targeting'],
        'analytics' => ['label' => 'Analytics', 'description' => 'Impressions, clicks and click-through rate per day.', 'group' => 'insights'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /**
     * @param  list<string>  $planList  a plan's `social_proof_features` (may contain '*')
     * @return list<string>
     */
    public static function expand(array $planList): array
    {
        return in_array('*', $planList, true) ? self::keys() : array_values(array_intersect(self::keys(), $planList));
    }
}
