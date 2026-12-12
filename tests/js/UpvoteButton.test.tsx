import { UpvoteButton } from '@/Components/domain/UpvoteButton';
import { ToastProvider } from '@/Components/ui/Toast';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReactNode } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const visit = vi.fn();
let authUser: { id: number } | null = { id: 1 };

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: { user: authUser } } }),
    router: { visit: (...a: unknown[]) => visit(...a) },
}));

const wrap = (ui: ReactNode) => render(<ToastProvider>{ui}</ToastProvider>);
const button = () => screen.getByRole('button', { name: /upvote/i });

function respond(status: number, body: unknown = {}) {
    return Promise.resolve({ ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) } as Response);
}

beforeEach(() => {
    visit.mockReset();
    authUser = { id: 1 };
});

describe('UpvoteButton', () => {
    it('updates optimistically, then settles on the server state', async () => {
        let resolve!: (r: Response) => void;
        const fetchMock = vi.fn(() => new Promise<Response>((r) => (resolve = r)));
        vi.stubGlobal('fetch', fetchMock);
        wrap(<UpvoteButton slug="acme" count={4} voted={false} />);

        await userEvent.click(button());
        expect(button()).toHaveAttribute('aria-pressed', 'true');
        expect(button()).toHaveTextContent('5'); // optimistic, request still in flight
        expect(fetchMock).toHaveBeenCalledWith('/products/acme/vote', expect.objectContaining({ method: 'POST' }));

        resolve(await respond(200, { voted: true, count: 7 })); // others voted meanwhile
        await waitFor(() => expect(button()).toHaveTextContent('7'));
        expect(button()).toHaveAttribute('aria-pressed', 'true');
    });

    it('sends DELETE to remove an existing vote', async () => {
        const fetchMock = vi.fn(() => respond(200, { voted: false, count: 3 }));
        vi.stubGlobal('fetch', fetchMock);
        wrap(<UpvoteButton slug="acme" count={4} voted />);

        await userEvent.click(button());

        await waitFor(() => expect(button()).toHaveTextContent('3'));
        expect(fetchMock).toHaveBeenCalledWith('/products/acme/vote', expect.objectContaining({ method: 'DELETE' }));
        expect(button()).toHaveAttribute('aria-pressed', 'false');
    });

    it('rolls back the optimistic count and shows a toast when the request fails', async () => {
        vi.stubGlobal('fetch', vi.fn(() => respond(500)));
        wrap(<UpvoteButton slug="acme" count={4} voted={false} />);

        await userEvent.click(button());

        await waitFor(() => expect(button()).toHaveTextContent('4'));
        expect(button()).toHaveAttribute('aria-pressed', 'false');
        expect(await screen.findByText('Could not save your vote')).toBeInTheDocument();
    });

    it('rolls back when the network is down', async () => {
        vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new TypeError('offline'))));
        wrap(<UpvoteButton slug="acme" count={2} voted />);

        await userEvent.click(button());

        await waitFor(() => expect(button()).toHaveAttribute('aria-pressed', 'true'));
        expect(button()).toHaveTextContent('2');
        expect(await screen.findByText('Could not save your vote')).toBeInTheDocument();
    });

    it('explains rate limiting', async () => {
        vi.stubGlobal('fetch', vi.fn(() => respond(429)));
        wrap(<UpvoteButton slug="acme" count={1} />);

        await userEvent.click(button());

        expect(await screen.findByText(/voting too fast/i)).toBeInTheDocument();
        expect(button()).toHaveTextContent('1');
    });

    it('sends guests to the login page without calling the API', async () => {
        authUser = null;
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        wrap(<UpvoteButton slug="acme" count={4} />);

        await userEvent.click(button());

        expect(visit).toHaveBeenCalledWith('/login');
        expect(fetchMock).not.toHaveBeenCalled();
        expect(button()).toHaveTextContent('4');
    });

    it('ignores a second click while a request is in flight', async () => {
        const fetchMock = vi.fn(() => new Promise<Response>(() => undefined));
        vi.stubGlobal('fetch', fetchMock);
        wrap(<UpvoteButton slug="acme" count={4} />);

        await userEvent.click(button());
        await userEvent.click(button());

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(button()).toHaveTextContent('5');
    });
});
