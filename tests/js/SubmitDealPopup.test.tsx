import Preview from '@/Pages/Submit/Preview';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ComponentProps, ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
    router: { post },
    usePage: () => ({ props: { errors: {} } }),
}));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }: { children: ReactNode }) => <main>{children}</main> }));
vi.mock('@/Components/admin/AdminFlash', () => ({ AdminFlash: () => null }));

const show = (promo_description = '', recommend_deal = true) => {
    const props = {
        submission: { id: 1, domain: 'acme.test', website_url: 'https://acme.test', recommend_deal },
        draft: {
            name: 'Acme', tagline: '', description: '', categories: [], tags: [], features: [], pricing_model: 'free',
            links: [], alternatives_to: ['Notion'], promo_description,
        },
        provenance: {},
        unmatched_categories: [],
        assets: { logo_url: null, screenshot_url: null },
        options: { categories: [], pricing: ['free'] },
        uploads: { mimes: ['image/png'], logo_max_bytes: 1048576, screenshot_max_bytes: 1048576 },
        urls: { submit: '/submit', progress: '/progress', logo: '/logo', screenshot: '/shot' },
        duplicate: null,
    } as unknown as ComponentProps<typeof Preview>;
    render(<Preview {...props} />);
    return userEvent.click(screen.getByRole('button', { name: 'Submit for review' }));
};

describe('deal popup on submit', () => {
    beforeEach(() => post.mockClear());

    it('recommends a deal, and submits without one when asked to', async () => {
        await show();
        expect(await screen.findByRole('dialog', { name: 'Add a deal before you submit?' })).toBeTruthy();
        expect(post).not.toHaveBeenCalled();

        await userEvent.click(screen.getByRole('button', { name: 'Submit without a deal' }));
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][1]).toMatchObject({ name: 'Acme', promo_description: null });
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });

    it('takes you to the deal field when you want to add one', async () => {
        await show();
        await userEvent.click(await screen.findByRole('button', { name: 'Add a deal' }));

        await waitFor(() => expect(document.activeElement?.id).toBe('promo_description'));
        expect(post).not.toHaveBeenCalled();
    });

    it('stays out of the way when there is a deal, or when editing an existing listing', async () => {
        await show('30% off the first 3 months');
        await waitFor(() => expect(post).toHaveBeenCalledTimes(1));
        document.body.innerHTML = '';
        await show('', false);
        await waitFor(() => expect(post).toHaveBeenCalledTimes(2));
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});
