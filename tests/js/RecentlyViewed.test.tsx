import { RecentlyViewed } from '@/Components/domain/RecentlyViewed';
import {
    clearRecentlyViewed,
    getRecentlyViewed,
    recordProductView,
    RECENTLY_VIEWED_KEY,
    RECENTLY_VIEWED_MAX,
} from '@/lib/recentlyViewed';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

const product = (slug: string, extra: Partial<{ tagline: string | null; logo_url: string | null }> = {}) => ({
    slug,
    name: slug.toUpperCase(),
    tagline: `${slug} tagline`,
    logo_url: null,
    ...extra,
});

beforeEach(() => localStorage.clear());

describe('recentlyViewed store', () => {
    it('returns most recent first and moves a re-viewed product to the front without duplicating it', () => {
        recordProductView(product('alpha'), 1);
        recordProductView(product('beta'), 2);
        recordProductView(product('alpha'), 3);

        expect(getRecentlyViewed().map((p) => p.slug)).toEqual(['alpha', 'beta']);
    });

    it(`keeps at most ${RECENTLY_VIEWED_MAX} products, dropping the oldest`, () => {
        for (let i = 0; i < RECENTLY_VIEWED_MAX + 3; i++) recordProductView(product(`p${i}`), i);

        const slugs = getRecentlyViewed().map((p) => p.slug);
        expect(slugs).toHaveLength(RECENTLY_VIEWED_MAX);
        expect(slugs[0]).toBe(`p${RECENTLY_VIEWED_MAX + 2}`);
        expect(slugs).not.toContain('p0');
    });

    it('can leave out the product currently being viewed', () => {
        recordProductView(product('alpha'), 1);
        recordProductView(product('beta'), 2);

        expect(getRecentlyViewed('beta').map((p) => p.slug)).toEqual(['alpha']);
    });

    it('ignores malformed or tampered storage instead of throwing', () => {
        localStorage.setItem(RECENTLY_VIEWED_KEY, '{not json');
        expect(getRecentlyViewed()).toEqual([]);

        localStorage.setItem(
            RECENTLY_VIEWED_KEY,
            JSON.stringify([{ slug: 'ok', name: 'OK', tagline: null, logo_url: null, viewed_at: 1 }, { slug: 5 }, null, 'x']),
        );
        expect(getRecentlyViewed().map((p) => p.slug)).toEqual(['ok']);
    });

    it('clears the history', () => {
        recordProductView(product('alpha'), 1);
        clearRecentlyViewed();
        expect(getRecentlyViewed()).toEqual([]);
    });
});

describe('RecentlyViewed component', () => {
    it('renders nothing when the visitor has no history', () => {
        const { container } = render(<RecentlyViewed />);
        expect(container).toBeEmptyDOMElement();
    });

    it('links to recently viewed products, excluding the current one', () => {
        recordProductView(product('alpha'), 1);
        recordProductView(product('beta'), 2);
        recordProductView(product('gamma'), 3);

        render(<RecentlyViewed excludeSlug="gamma" />);

        const links = screen.getAllByRole('link');
        expect(links.map((a) => a.getAttribute('href'))).toEqual(['/products/beta', '/products/alpha']);
        expect(screen.getByText('beta tagline')).toBeInTheDocument();
        expect(screen.queryByText('GAMMA')).not.toBeInTheDocument();
    });

    it('respects the limit', () => {
        ['a', 'b', 'c', 'd'].forEach((s, i) => recordProductView(product(s), i));
        render(<RecentlyViewed limit={2} />);
        expect(screen.getAllByRole('link')).toHaveLength(2);
    });

    it('clears the history and hides itself', async () => {
        recordProductView(product('alpha'), 1);
        render(<RecentlyViewed />);

        await userEvent.click(screen.getByRole('button', { name: /clear history/i }));

        expect(screen.queryByRole('heading', { name: /recently viewed/i })).not.toBeInTheDocument();
        expect(localStorage.getItem(RECENTLY_VIEWED_KEY)).toBeNull();
    });
});
