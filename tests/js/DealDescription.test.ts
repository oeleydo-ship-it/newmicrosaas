import {
    DEAL_REQUIRED_MESSAGE,
    DEAL_VAGUE_MESSAGE,
    dealDescriptionProblem,
    makePreviewSchema,
    PreviewFormValues,
    previewSchema,
    toPayload,
} from '@/Pages/Submit/previewSchema';
import { describe, expect, it } from 'vitest';

const values = (over: Partial<PreviewFormValues> = {}): PreviewFormValues => ({
    name: 'Acme Notes',
    tagline: '',
    description: '',
    categories: [],
    tags: '',
    features: [],
    pricing_model: 'freemium',
    starting_price: '',
    affiliate_commission: '',
    promo_code: '',
    promo_description: '30% off the first 3 months',
    launch_mode: 'existing',
    launch_date: '',
    founders: '',
    tech_stack: [],
    indie_tags: [],
    alternatives_to: ['Evernote'],
    is_unique: false,
    status_badges: [],
    links: [],
    ...over,
});

const issueFor = (schema: ReturnType<typeof makePreviewSchema>, v: PreviewFormValues) => {
    const r = schema.safeParse(v);
    return r.success ? null : (r.error.issues.find((i) => i.path[0] === 'promo_description')?.message ?? null);
};

describe('dealDescriptionProblem (mirror of DealDescription::problem)', () => {
    it.each([
        ['', DEAL_REQUIRED_MESSAGE],
        ['   \t\n ', DEAL_REQUIRED_MESSAGE],
        ['<b> </b><br>', DEAL_REQUIRED_MESSAGE],
        ['10% off', DEAL_VAGUE_MESSAGE],
        ['N/A', DEAL_VAGUE_MESSAGE],
        ['   none   ', DEAL_VAGUE_MESSAGE],
        ['No deal yet.', DEAL_VAGUE_MESSAGE],
        ['no discounts currently', DEAL_VAGUE_MESSAGE],
        ['Not applicable', DEAL_VAGUE_MESSAGE],
        ['------------', DEAL_VAGUE_MESSAGE],
        ['1234567890123', DEAL_VAGUE_MESSAGE],
    ])('flags %j', (input, message) => {
        expect(dealDescriptionProblem(input)).toBe(message);
    });

    it.each(['30% off the first 3 months', 'Free extra seat for teams', 'Lifetime deal: €49 once', 'Réduction de 20 % la première année'])(
        'accepts %j',
        (input) => {
            expect(dealDescriptionProblem(input)).toBeNull();
        },
    );
});

describe('preview schema', () => {
    it('requires a meaningful deal description for a new listing', () => {
        const schema = makePreviewSchema({ requireDeal: true });
        expect(issueFor(schema, values({ promo_description: '   ' }))).toBe(DEAL_REQUIRED_MESSAGE);
        expect(issueFor(schema, values({ promo_description: 'none' }))).toBe(DEAL_VAGUE_MESSAGE);
        expect(issueFor(schema, values())).toBeNull();
    });

    it('keeps the promo code optional when a description is given', () => {
        expect(makePreviewSchema({ requireDeal: true }).safeParse(values({ promo_code: '' })).success).toBe(true);
    });

    it('keeps the description optional for re-edits (default schema)', () => {
        expect(issueFor(previewSchema, values({ promo_description: '' }))).toBeNull();
        expect(issueFor(makePreviewSchema({ requireDeal: false }), values({ promo_description: '' }))).toBeNull();
    });

    it('enforces the 240 character limit either way', () => {
        expect(issueFor(previewSchema, values({ promo_description: 'a'.repeat(241) }))).toBe('Max 240 characters.');
    });

    it('sends whitespace-collapsed text and null for blanks', () => {
        expect(toPayload(values({ promo_description: '  Free   extra\nseat  ', promo_code: '  ' }))).toMatchObject({
            promo_description: 'Free extra seat',
            promo_code: null,
        });
        expect(toPayload(values({ promo_description: '   ' })).promo_description).toBeNull();
    });
});
