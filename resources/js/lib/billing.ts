/** Where each sponsored slot appears (keys match BillingPlan::SLOTS). */
export const SLOT_LABELS: Record<string, string> = {
    home: 'Homepage, in the Sponsored row under the hero',
    directory: 'Top of the product directory (/products)',
};

export const SLOT_SHORT: Record<string, string> = {
    home: 'Homepage',
    directory: 'Directory',
};

/** What a plan unlocks, as resolved by App\Domain\Billing\Services\PlanFeatures::describe(). */
export interface PlanFeatureSet {
    plan: string;
    uptime_monitoring: boolean;
    uptime_interval_minutes: number | null;
    uptime_monitors_max: number;
    seo_audits: boolean;
    seo_audit_interval_days: number | null;
    seo_manual_audits_per_day: number;
    widget_types: string[];
    widget_unbranded: boolean;
    social_proof_features: string[];
    social_proof_messages_max: number;
}

const every = (n: number | null, unit: string) => (n === null ? null : n === 1 ? `every ${unit}` : `every ${n} ${unit}s`);

/** The feature bullets of a plan card (pricing page and Dashboard → Billing & plans). */
export function planRows(f: PlanFeatureSet, catalogCount: number) {
    return [
        { group: 'Uptime', ok: f.uptime_monitoring, text: f.uptime_monitoring ? `${f.uptime_monitors_max} website${f.uptime_monitors_max === 1 ? '' : 's'}, checked ${every(f.uptime_interval_minutes, 'minute')}` : 'Uptime monitoring' },
        { group: 'SEO', ok: f.seo_audits, text: `${f.seo_manual_audits_per_day} SEO audit${f.seo_manual_audits_per_day === 1 ? '' : 's'} a day` },
        { group: 'SEO', ok: f.seo_audit_interval_days !== null, text: f.seo_audit_interval_days !== null ? `Scheduled re-audits ${every(f.seo_audit_interval_days, 'day')} + drop alerts` : 'Scheduled SEO re-audits' },
        { group: 'Social proof', ok: true, text: `${f.social_proof_features.length} of ${catalogCount} social-proof features` },
        { group: 'Social proof', ok: f.social_proof_features.includes('realtime'), text: 'Real-time popups (instant, WebSockets)' },
        { group: 'Social proof', ok: f.social_proof_messages_max > 0, text: f.social_proof_messages_max > 0 ? `${f.social_proof_messages_max} custom announcements` : 'Custom announcements' },
        { group: 'Widgets', ok: f.widget_types.length > 1, text: `Embeds: ${f.widget_types.join(', ')}` },
        { group: 'Widgets', ok: f.widget_unbranded, text: 'Remove "verified by" branding' },
    ];
}
