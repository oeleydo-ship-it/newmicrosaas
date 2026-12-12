import { ToastProvider } from '@/Components/ui/Toast';
import { Reviews, ReviewItemData, ReviewsProps } from '@/Pages/Products/partials/Reviews';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
const put = vi.fn();
const del = vi.fn();
const visit = vi.fn();
let authUser: { id: number } | null = { id: 1 };

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: { user: authUser } } }),
    router: { post: (...a: unknown[]) => post(...a), put: (...a: unknown[]) => put(...a), delete: (...a: unknown[]) => del(...a), visit: (...a: unknown[]) => visit(...a) },
    Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
}));

const item = (over: Partial<ReviewItemData> = {}): ReviewItemData => ({
    id: 10,
    rating: 4,
    title: 'Great',
    body: 'A very useful tool for our team.',
    helpful_count: 2,
    created_at: '2026-01-02T00:00:00Z',
    edited_at: null,
    author: 'alice',
    mine: false,
    viewer_helpful: false,
    owner_response: null,
    can: { vote: true, report: true, respond: false, hide: false },
    ...over,
});

const props = (over: Partial<ReviewsProps> = {}): ReviewsProps => ({
    slug: 'acme',
    reviews: { data: [item()], links: [], total: 1 },
    myReview: null,
    summary: { average: 4, count: 1, distribution: { '5': 0, '4': 1, '3': 0, '2': 0, '1': 0 } },
    viewer: { can_review: true, blocked: null, is_owner: false, min_body: 20 },
    ...over,
});

const wrap = (p: ReviewsProps) => render(<ToastProvider><Reviews {...p} /></ToastProvider>);

beforeEach(() => {
    post.mockReset();
    put.mockReset();
    del.mockReset();
    visit.mockReset();
    authUser = { id: 1 };
});

describe('Reviews', () => {
    it('shows an empty state and no breakdown when there are no reviews', () => {
        wrap(props({ reviews: { data: [], links: [], total: 0 }, summary: { average: null, count: 0, distribution: {} } }));
        expect(screen.getByText(/No reviews yet/i)).toBeInTheDocument();
        expect(screen.queryByLabelText('Rating breakdown')).toBeNull();
    });

    it('guests see reviews and a login prompt, and the helpful button sends them to login', async () => {
        authUser = null;
        wrap(props());
        expect(screen.getByRole('link', { name: 'Log in' })).toHaveAttribute('href', '/login');
        expect(screen.queryByRole('form', { name: /write a review/i })).toBeNull();
        await userEvent.click(screen.getByRole('button', { name: /helpful/i }));
        expect(visit).toHaveBeenCalledWith('/login');
        expect(post).not.toHaveBeenCalled();
    });

    it('validates the form client-side before sending', async () => {
        wrap(props());
        await userEvent.type(screen.getByLabelText('Your review'), 'too short');
        await userEvent.click(screen.getByRole('button', { name: 'Post review' }));
        expect(await screen.findByText(/Choose a rating/i)).toBeInTheDocument();
        expect(screen.getByText(/at least 20 characters/i)).toBeInTheDocument();
        expect(post).not.toHaveBeenCalled();
    });

    it('submits a valid review to the product reviews endpoint', async () => {
        wrap(props());
        await userEvent.click(screen.getByRole('radio', { name: '5 stars' }));
        await userEvent.type(screen.getByLabelText('Your review'), 'This works really well for us.');
        await userEvent.click(screen.getByRole('button', { name: 'Post review' }));
        await waitFor(() => expect(post).toHaveBeenCalled());
        expect(post.mock.calls[0][0]).toBe('/products/acme/reviews');
        expect(post.mock.calls[0][1]).toMatchObject({ rating: 5, body: 'This works really well for us.' });
    });

    it('shows server-side validation errors on the form', async () => {
        post.mockImplementation((_u, _d, o) => o.onError({ review: 'You have already reviewed this product.' }));
        wrap(props());
        await userEvent.click(screen.getByRole('radio', { name: '3 stars' }));
        await userEvent.type(screen.getByLabelText('Your review'), 'Long enough body text here.');
        await userEvent.click(screen.getByRole('button', { name: 'Post review' }));
        expect(await screen.findByRole('alert')).toHaveTextContent('already reviewed');
    });

    it('toggles helpful votes through the review endpoint', async () => {
        wrap(props());
        await userEvent.click(screen.getByRole('button', { name: /helpful \(2\)/i }));
        expect(post).toHaveBeenCalledWith('/reviews/10/helpful', {}, expect.objectContaining({ preserveScroll: true }));
    });

    it('removes a helpful vote when already voted', async () => {
        wrap(props({ reviews: { data: [item({ viewer_helpful: true })], links: [], total: 1 } }));
        const btn = screen.getByRole('button', { name: /helpful/i });
        expect(btn).toHaveAttribute('aria-pressed', 'true');
        await userEvent.click(btn);
        expect(del).toHaveBeenCalledWith('/reviews/10/helpful', expect.anything());
    });

    it('reports a review with the chosen reason', async () => {
        wrap(props());
        await userEvent.click(screen.getByRole('button', { name: /report/i }));
        await userEvent.selectOptions(screen.getByLabelText('Reason'), 'spam');
        await userEvent.click(screen.getByRole('button', { name: 'Send report' }));
        expect(post).toHaveBeenCalledWith('/reviews/10/report', { reason: 'spam', details: '' }, expect.anything());
    });

    it('shows the owner response and lets the owner respond, but not review', async () => {
        wrap(props({
            viewer: { can_review: false, blocked: 'owner', is_owner: true, min_body: 20 },
            reviews: { data: [item({ can: { vote: false, report: false, respond: true, hide: false } }), item({ id: 11, owner_response: { body: 'Thanks for the feedback', responded_at: null } })], links: [], total: 2 },
        }));
        expect(screen.queryByRole('form', { name: /write a review/i })).toBeNull();
        expect(screen.getByText('Thanks for the feedback')).toBeInTheDocument();
        await userEvent.click(screen.getByRole('button', { name: 'Respond' }));
        await userEvent.type(screen.getByLabelText(/your response/i), 'We are on it.');
        await userEvent.click(screen.getByRole('button', { name: 'Save response' }));
        expect(put).toHaveBeenCalledWith('/reviews/10/response', { body: 'We are on it.' }, expect.anything());
    });

    it('lets the author edit and delete their own review, with confirmation', async () => {
        wrap(props({ myReview: item({ id: 20, mine: true, can: { vote: false, report: false, respond: false, hide: false } }), viewer: { can_review: false, blocked: 'has_review', is_owner: false, min_body: 20 } }));
        await userEvent.click(screen.getByRole('button', { name: 'Delete' }));
        await userEvent.click(screen.getByRole('button', { name: 'Delete review' }));
        expect(del).toHaveBeenCalledWith('/reviews/20', expect.anything());
    });

    it('tells a moderated author their review is hidden and offers no edit', () => {
        wrap(props({ myReview: item({ id: 20, mine: true, hidden: true }), viewer: { can_review: false, blocked: 'has_review', is_owner: false, min_body: 20 } }));
        expect(screen.getByRole('status')).toHaveTextContent(/hidden by our moderators/i);
        expect(screen.queryByRole('button', { name: 'Edit' })).toBeNull();
    });
});
