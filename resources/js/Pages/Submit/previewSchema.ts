import { LISTING_LIMITS as L } from '@/lib/listingLimits';
import { z } from 'zod';

/**
 * Client mirror of App\Http\Requests\Submission\ListingEditRequest. Every number comes from the generated
 * lib/listingLimits.ts (php artisan listing:export-limits, kept in step with ListingSchema by a test). This is UX only:
 * the server validates again and is authoritative.
 */
const httpUrl = (v: string) => {
    try {
        const u = new URL(v);
        return (u.protocol === 'http:' || u.protocol === 'https:') && u.hostname !== '' && u.username === '' && u.password === '';
    } catch {
        return false;
    }
};

/** Comma-separated tags -> trimmed, lowercased, de-duplicated, empty ones dropped (what the server also does). */
export const parseTags = (raw: string): string[] => Array.from(new Set(raw.split(',').map((t) => t.trim().toLowerCase()).filter(Boolean)));

export const DEAL_MIN = 10;
export const DEAL_MAX = 240;
export const DEAL_REQUIRED_MESSAGE =
    'Describe the deal or perk you offer directory visitors, e.g. "30% off the first 3 months" or "Free extra seat for teams".';
export const DEAL_VAGUE_MESSAGE = 'Describe a real deal or perk (at least 10 characters), not a placeholder like "n/a" or "none".';

/** Same placeholder list as App\Domain\Catalog\Support\DealDescription::PLACEHOLDER. */
const DEAL_PLACEHOLDER =
    /^(n\/?a|na|none|nothing|null|nil|tbd|tba|todo|test|asdf+|x+|-+|\.+|not applicable|coming soon|no(ne)?\s+(deal|perk|promo|promotion|discount|offer|code)s?(\s+(yet|available|currently|at the moment|for now|right now))?)[.!]*$/u;

/** Client mirror of DealDescription::problem(): null when the description is acceptable, else the message. */
export function dealDescriptionProblem(raw: string): string | null {
    const text = raw.replace(/<[^>]*>/g, '').replace(/\s+/gu, ' ').trim();
    if (text === '') return DEAL_REQUIRED_MESSAGE;
    const letters = text.match(/\p{L}/gu)?.length ?? 0;
    if ([...text].length < DEAL_MIN || letters < 3 || DEAL_PLACEHOLDER.test(text.toLowerCase())) return DEAL_VAGUE_MESSAGE;
    return null;
}

const baseSchema = z.object({
    name: z.string().trim().min(1, 'Give the product a name.').max(L.name, `Max ${L.name} characters.`),
    tagline: z.string().max(L.tagline, `Max ${L.tagline} characters.`),
    description: z.string().max(L.description, `Max ${L.description} characters.`),
    categories: z.array(z.number()).max(L.categories.maxItems, `Pick at most ${L.categories.maxItems} categories.`),
    tags: z.string().superRefine((raw, ctx) => {
        const tags = parseTags(raw);
        if (tags.length > L.tags.maxItems) ctx.addIssue({ code: 'custom', message: `Use at most ${L.tags.maxItems} tags.` });
        if (tags.some((t) => t.length > L.tags.maxLength)) ctx.addIssue({ code: 'custom', message: `Each tag can be at most ${L.tags.maxLength} characters.` });
    }),
    features: z
        .array(z.object({ value: z.string().max(L.features.maxLength, `Max ${L.features.maxLength} characters.`) }))
        .max(L.features.maxItems, `Max ${L.features.maxItems} features.`),
    pricing_model: z.enum(L.pricingModels),
    starting_price: z.string().max(40, 'Max 40 characters.'),
    affiliate_commission: z.string().max(60, 'Max 60 characters.'),
    promo_code: z.string().max(60, 'Max 60 characters.'),
    promo_description: z.string().max(DEAL_MAX, `Max ${DEAL_MAX} characters.`),
    launch_mode: z.enum(['existing', 'scheduled']),
    launch_date: z.string(),
    founders: z.string(),
    tech_stack: z.array(z.string().max(50)).max(20, 'Select at most 20 technologies.'),
    indie_tags: z.array(z.string().max(40)).max(10),
    alternatives_to: z.array(z.string().max(60)).max(3, 'Select at most 3 tools.'),
    is_unique: z.boolean(),
    status_badges: z.array(z.string()).max(4),
    links: z
        .array(
            z.object({
                label: z.string().trim().min(1, 'Give the link a label.').max(L.links.labelMax, `Max ${L.links.labelMax} characters.`),
                url: z.string().trim().max(L.links.urlMax).refine(httpUrl, 'Use a full http:// or https:// address.'),
            }),
        )
        .max(L.links.maxItems, `Max ${L.links.maxItems} links.`),
});

/**
 * @param requireDeal true for the first submission of a new listing (the server sends submission.requires_deal);
 * re-edits of an existing listing keep the deal description optional.
 */
export const makePreviewSchema = ({ requireDeal = false }: { requireDeal?: boolean } = {}) =>
    baseSchema.superRefine((v, ctx) => {
        if (requireDeal) {
            const problem = dealDescriptionProblem(v.promo_description);
            if (problem) ctx.addIssue({ code: 'custom', path: ['promo_description'], message: problem });
        }
        if (!v.is_unique && v.alternatives_to.every((s) => s.trim() === '')) {
            ctx.addIssue({
                code: 'custom',
                path: ['alternatives_to'],
                message: 'Pick at least one tool this is an alternative to, or mark the product as unique.',
            });
        }
        if (v.launch_mode === 'scheduled' && v.launch_date.trim() === '') {
            ctx.addIssue({
                code: 'custom',
                path: ['launch_date'],
                message: 'Select a launch date.',
            });
        }
    });

/** Without the deal requirement (re-edits); kept for existing callers. */
export const previewSchema = makePreviewSchema();

export type PreviewFormValues = z.infer<typeof baseSchema>;

/** The wire format the server expects. */
export function toPayload(v: PreviewFormValues) {
    return {
        name: v.name.trim(),
        tagline: v.tagline,
        description: v.description,
        categories: v.categories,
        tags: parseTags(v.tags),
        features: v.features.map((f) => f.value.trim()).filter(Boolean),
        pricing_model: v.pricing_model,
        starting_price: v.starting_price.trim() || null,
        affiliate_commission: v.affiliate_commission.trim() || null,
        promo_code: v.promo_code.trim() || null,
        promo_description: v.promo_description.replace(/\s+/g, ' ').trim() || null,
        launch_mode: v.launch_mode,
        launch_date: v.launch_mode === 'scheduled' ? v.launch_date : null,
        founders: Array.from(new Set(v.founders.split(',').map((s) => s.trim()).filter(Boolean))).slice(0, 10),
        tech_stack: Array.from(new Set(v.tech_stack.map((s) => s.trim()).filter(Boolean))).slice(0, 20),
        indie_tags: Array.from(new Set(v.indie_tags.map((s) => s.trim()).filter(Boolean))).slice(0, 10),
        alternatives_to: v.is_unique ? [] : Array.from(new Set(v.alternatives_to.map((s) => s.trim()).filter(Boolean))).slice(0, 3),
        is_unique: v.is_unique,
        status_badges: v.status_badges,
        links: v.links.map((l) => ({ label: l.label.trim(), url: l.url.trim() })),
    };
}
