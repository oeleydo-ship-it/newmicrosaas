import { SocialCard, SocialPreview } from '@/Components/tools/SocialPreview';
import { contrastRatio, formatRatio, parseColor, relativeLuminance, wcagResults } from '@/lib/contrast';
import { buildUtmUrl, copyText } from '@/lib/utm';
import ContrastChecker from '@/Pages/Tools/ContrastChecker';
import UtmBuilder from '@/Pages/Tools/UtmBuilder';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));

const utm = { utm_source: 'newsletter', utm_medium: 'email', utm_campaign: 'spring launch' };

describe('buildUtmUrl', () => {
    it('adds the UTM parameters and encodes values', () => {
        const r = buildUtmUrl('https://example.com/pricing', utm);
        expect(r).toEqual({
            ok: true,
            url: 'https://example.com/pricing?utm_source=newsletter&utm_medium=email&utm_campaign=spring%20launch',
            replaced: [],
        });
    });

    it('keeps existing query parameters byte-for-byte, in order, plus the #fragment', () => {
        const r = buildUtmUrl('https://example.com/p?plan=pro&q=a%20b&flag&tag=1&tag=2#faq', { ...utm, utm_content: 'hero' });
        expect(r.ok && r.url).toBe(
            'https://example.com/p?plan=pro&q=a%20b&flag&tag=1&tag=2&utm_source=newsletter&utm_medium=email&utm_campaign=spring%20launch&utm_content=hero#faq',
        );
    });

    it('replaces a UTM key that is already present instead of duplicating it', () => {
        const r = buildUtmUrl('https://example.com/?utm_source=old&ref=x', utm);
        expect(r.ok && r.url).toBe('https://example.com/?ref=x&utm_source=newsletter&utm_medium=email&utm_campaign=spring%20launch');
        expect(r.ok && r.replaced).toEqual(['utm_source']);
    });

    it('adds https:// to a bare domain, including one with a port', () => {
        expect(buildUtmUrl('example.com', utm).ok).toBe(true);
        const r = buildUtmUrl('example.com:8080/a', utm);
        expect(r.ok && r.url).toMatch(/^https:\/\/example\.com:8080\/a\?utm_source=/);
    });

    it('leaves out empty optional fields and trims values', () => {
        const r = buildUtmUrl('https://example.com', { utm_source: ' x ', utm_medium: 'y', utm_campaign: 'z', utm_term: '  ' });
        expect(r.ok && r.url).toBe('https://example.com?utm_source=x&utm_medium=y&utm_campaign=z');
    });

    it('rejects non-web schemes, invalid URLs and missing required fields', () => {
        expect(buildUtmUrl('javascript:alert(1)', utm)).toMatchObject({ ok: false });
        expect(buildUtmUrl('mailto:a@b.co', utm)).toMatchObject({ ok: false });
        expect(buildUtmUrl('ftp://example.com', utm)).toMatchObject({ ok: false });
        expect(buildUtmUrl('', utm)).toMatchObject({ ok: false });
        expect(buildUtmUrl('https://exa mple.com', utm)).toMatchObject({ ok: false });
        expect(buildUtmUrl('https://example.com', { utm_source: 'x' })).toEqual({
            ok: false,
            error: 'Fill in the campaign medium, campaign name.',
        });
    });
});

describe('copyText', () => {
    afterEach(() => vi.restoreAllMocks());

    it('uses the Clipboard API when available', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        await expect(copyText('hello')).resolves.toBe(true);
        expect(writeText).toHaveBeenCalledWith('hello');
    });
});

describe('UtmBuilder page', () => {
    it('builds the URL as you type and copies it', async () => {
        const user = userEvent.setup();
        // After setup(): user-event installs its own clipboard stub.
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        render(<UtmBuilder />);

        await user.type(screen.getByLabelText('Website URL'), 'example.com/?a=1');
        await user.type(screen.getByLabelText(/Campaign source/), 'x');
        expect(screen.getByText('Fill in the campaign medium, campaign name.')).toBeInTheDocument();
        await user.type(screen.getByLabelText(/Campaign medium/), 'social');
        await user.type(screen.getByLabelText(/Campaign name/), 'launch');

        expect(screen.getByTestId('utm-output')).toHaveTextContent('https://example.com/?a=1&utm_source=x&utm_medium=social&utm_campaign=launch');
        await user.click(screen.getByRole('button', { name: /Copy URL/ }));
        expect(writeText).toHaveBeenCalledWith('https://example.com/?a=1&utm_source=x&utm_medium=social&utm_campaign=launch');
        expect(screen.getByRole('button', { name: /Copied/ })).toBeInTheDocument();
    });
});

describe('contrast', () => {
    it('parses hex and rgb() colours and rejects others', () => {
        expect(parseColor('#fff')).toEqual({ r: 255, g: 255, b: 255 });
        expect(parseColor('1A2b3C')).toEqual({ r: 26, g: 43, b: 60 });
        expect(parseColor('rgb(10, 20, 30)')).toEqual({ r: 10, g: 20, b: 30 });
        expect(parseColor('rgb(300, 0, 0)')).toBeNull();
        expect(parseColor('#12345')).toBeNull();
        expect(parseColor('red')).toBeNull();
    });

    it('computes WCAG relative luminance and ratios', () => {
        expect(relativeLuminance({ r: 0, g: 0, b: 0 })).toBe(0);
        expect(relativeLuminance({ r: 255, g: 255, b: 255 })).toBe(1);
        expect(contrastRatio({ r: 0, g: 0, b: 0 }, { r: 255, g: 255, b: 255 })).toBeCloseTo(21, 5);
        // Order does not matter.
        const a = parseColor('#777777')!;
        const b = parseColor('#ffffff')!;
        expect(contrastRatio(a, b)).toBeCloseTo(contrastRatio(b, a), 10);
        expect(contrastRatio(a, b)).toBeCloseTo(4.48, 2);
    });

    it('applies AA/AAA thresholds without rounding a failure into a pass', () => {
        const grey = contrastRatio(parseColor('#777777')!, parseColor('#ffffff')!); // ≈4.478
        expect(wcagResults(grey)).toEqual({ aaNormal: false, aaLarge: true, aaaNormal: false, aaaLarge: false, uiComponents: true });
        expect(formatRatio(grey)).toBe('4.47:1');
        expect(formatRatio(4.4999)).toBe('4.49:1');
        expect(wcagResults(7)).toMatchObject({ aaNormal: true, aaaNormal: true, aaaLarge: true });
        expect(wcagResults(2.99)).toMatchObject({ aaLarge: false, uiComponents: false });
    });

    it('shows results in the page and swaps colours', async () => {
        const user = userEvent.setup();
        render(<ContrastChecker />);

        const fg = screen.getByLabelText('Text colour');
        await user.clear(fg);
        await user.type(fg, '#000');
        const bg = screen.getByLabelText('Background colour');
        await user.clear(bg);
        await user.type(bg, '#fff');
        expect(screen.getByTestId('contrast-ratio')).toHaveTextContent('21.00:1');
        expect(screen.getByText(/AAA normal text/).textContent).toContain('Pass');

        await user.click(screen.getByRole('button', { name: 'Swap text and background colours' }));
        expect(screen.getByLabelText('Text colour')).toHaveValue('#fff');

        await user.clear(screen.getByLabelText('Text colour'));
        await user.type(screen.getByLabelText('Text colour'), 'nope');
        expect(screen.getByText(/Use a hex colour/)).toBeInTheDocument();
        expect(screen.queryByTestId('contrast-ratio')).not.toBeInTheDocument();
    });
});

const card = (over: Partial<SocialCard> = {}): SocialCard => ({
    title: 'Acme: ship faster',
    description: 'Roadmaps',
    site_name: 'Acme',
    host: 'acme.test',
    twitter: { card: 'summary_large_image', title: 'Acme on X', description: 'Roadmaps' },
    image: { url: 'https://acme.test/og.png', status: 'ok', preview: 'data:image/webp;base64,AAAA', width: 1200, height: 630 },
    notes: [],
    ...over,
});

describe('SocialPreview', () => {
    it('renders Open Graph and X cards with the server-made preview image', () => {
        render(<SocialPreview card={card()} />);
        expect(screen.getByTestId('og-card')).toHaveTextContent('Acme: ship faster');
        expect(screen.getByTestId('x-card')).toHaveTextContent('Acme on X');
        expect(screen.getByAltText('Open Graph image preview')).toHaveAttribute('src', 'data:image/webp;base64,AAAA');
        expect(screen.getByText(/1200×630 px/)).toBeInTheDocument();
    });

    it('never renders a remote or non-WebP image URL', () => {
        const { container } = render(
            <SocialPreview card={card({ image: { url: 'https://evil.test/x.png', status: 'ok', preview: 'https://evil.test/x.png', width: 1, height: 1 } })} />,
        );
        expect(container.querySelector('img')).toBeNull();
        expect(screen.getAllByText('No preview image')).toHaveLength(2);
    });

    it('lists notes and renders page text as text', () => {
        render(<SocialPreview card={card({ title: '<b>bold</b>', image: null, notes: ['No og:image or twitter:image.'] })} />);
        expect(screen.getByText('No og:image or twitter:image.')).toBeInTheDocument();
        expect(screen.getByTestId('og-card')).toHaveTextContent('<b>bold</b>');
        expect(document.querySelector('b')).toBeNull();
    });
});
