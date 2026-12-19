import Breadcrumbs from '@/Components/seo/Breadcrumbs';
import { renderPage } from '@/Components/seo/renderPage';
import SeoHead, { encodeJsonLd, SeoMeta } from '@/Components/seo/SeoHead';
import RelatedTopics, { RelatedLinks } from '@/Pages/Forum/partials/RelatedTopics';
import { render, screen, within } from '@testing-library/react';
import { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const headChildren: ReactNode[] = [];
let pageProps: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    // Render <Head> children inline so the test can inspect them.
    Head: ({ children }: { children: ReactNode }) => {
        headChildren.push(children);
        return <div data-testid="head">{children}</div>;
    },
    usePage: () => ({ props: pageProps }),
}));

const meta: SeoMeta = {
    title: 'A thread — Site',
    description: 'What worked for you?',
    canonical: 'https://newmicrosaas.com/forum/a-thread',
    robots: 'index, follow',
    og: { 'og:type': 'article', 'og:url': 'https://newmicrosaas.com/forum/a-thread' },
    twitter: { 'twitter:card': 'summary' },
    json_ld: [{ '@type': 'DiscussionForumPosting', text: '</script><b>x</b>' }],
};

beforeEach(() => {
    headChildren.length = 0;
    pageProps = {};
});

describe('SeoHead', () => {
    it('renders the resolved tags with the same head-keys as the server', () => {
        pageProps = { seo_meta: meta };
        const { container } = render(<SeoHead />);

        expect(container.querySelector('link[rel="canonical"]')?.getAttribute('href')).toBe(meta.canonical);
        expect(container.querySelector('link[rel="canonical"]')?.getAttribute('head-key')).toBe('canonical');
        expect(container.querySelector('meta[name="robots"]')?.getAttribute('content')).toBe('index, follow');
        expect(container.querySelector('meta[property="og:type"]')?.getAttribute('head-key')).toBe('og:type');
        const ld = container.querySelector('script[type="application/ld+json"]');
        expect(ld?.getAttribute('head-key')).toBe('ld-0');
        expect(ld?.innerHTML).not.toContain('</script>');
        expect(JSON.parse(ld!.innerHTML.replace(/\\u003c/g, '<')).text).toBe('</script><b>x</b>');
    });

    it('renders nothing without resolved meta (e.g. before the first server response)', () => {
        const { container } = render(<SeoHead />);
        expect(container.innerHTML).toBe('');
    });

    it('escapes "<" in JSON-LD', () => {
        expect(encodeJsonLd({ a: '<x>' })).toBe('{"a":"\\u003cx>"}');
    });
});

describe('renderPage', () => {
    it('renders SeoHead beside the page and keeps persistent layouts', () => {
        pageProps = { seo_meta: meta };
        const Page = Object.assign(({ name }: { name: string }) => <p>Hello {name}</p>, {
            layout: (page: ReactNode) => <section data-testid="layout">{page}</section>,
        });

        render(renderPage({ Component: Page as never, props: { name: 'Jo' }, key: 'k' }));

        expect(within(screen.getByTestId('layout')).getByText('Hello Jo')).toBeTruthy();
        expect(screen.getByTestId('head')).toBeTruthy();
    });
});

describe('Breadcrumbs', () => {
    it('links every crumb but the current page', () => {
        render(
            <Breadcrumbs
                items={[
                    { name: 'Home', url: '/' },
                    { name: 'Community', url: '/forum' },
                    { name: 'A thread', url: '/forum/a-thread' },
                ]}
            />,
        );

        const nav = screen.getByRole('navigation', { name: 'Breadcrumb' });
        expect(within(nav).getAllByRole('link').map((a) => a.getAttribute('href'))).toEqual(['/', '/forum']);
        expect(within(nav).getByText('A thread').getAttribute('aria-current')).toBe('page');
    });

    it('renders nothing for a single item', () => {
        const { container } = render(<Breadcrumbs items={[{ name: 'Home', url: '/' }]} />);
        expect(container.innerHTML).toBe('');
    });
});

describe('RelatedTopics', () => {
    const related: RelatedLinks = {
        threads: [{ title: 'Annual or monthly billing', href: '/forum/billing-abc', score: 4, comments_count: 1 }],
        hubs: [{ label: 'All General discussions', href: '/forum/t/general' }],
        author: {
            name: 'Jo Maker',
            username: 'maker_jo',
            products: [{ name: 'Agency Billing', href: '/products/agency-billing', tagline: 'Invoices', logo_url: null }],
        },
    };

    it('links related threads, hubs, the author and their products with descriptive anchors', () => {
        render(<RelatedTopics related={related} />);

        expect(screen.getByRole('link', { name: 'Annual or monthly billing' }).getAttribute('href')).toBe('/forum/billing-abc');
        expect(screen.getByRole('link', { name: 'All General discussions' }).getAttribute('href')).toBe('/forum/t/general');
        expect(screen.getByRole('link', { name: 'Jo Maker' }).getAttribute('href')).toBe('/u/maker_jo');
        expect(screen.getByRole('link', { name: /Agency Billing/ }).getAttribute('href')).toBe('/products/agency-billing');
        expect(screen.getByLabelText('1 reply')).toBeTruthy();
    });

    it('gives each copy of the panel its own heading id', () => {
        render(
            <>
                <RelatedTopics related={related} />
                <RelatedTopics related={related} />
            </>,
        );
        const ids = screen.getAllByRole('heading', { name: /Related topics/ }).map((h) => h.id);
        expect(new Set(ids).size).toBe(2);
    });
});
