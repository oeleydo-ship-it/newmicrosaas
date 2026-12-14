import { BookmarkButton } from '@/Components/domain/BookmarkButton';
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
const button = () => screen.getByRole('button', { name: /bookmark/i });

function respond(status: number, body: unknown = {}) {
    return Promise.resolve({ ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) } as Response);
}

beforeEach(() => {
    visit.mockReset();
    authUser = { id: 1 };
});

describe('BookmarkButton', () => {
    it('updates optimistically, then settles on the server state', async () => {
        let resolve!: (r: Response) => void;
        const fetchMock = vi.fn(() => new Promise<Response>((r) => (resolve = r)));
        const onChange = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        wrap(<BookmarkButton slug="acme" bookmarked={false} size="lg" onChange={onChange} />);

        await userEvent.click(button());
        expect(button()).toHaveAttribute('aria-pressed', 'true');
        expect(button()).toHaveTextContent('Saved');
        expect(fetchMock).toHaveBeenCalledWith('/products/acme/bookmark', expect.objectContaining({ method: 'POST' }));

        resolve(await respond(200, { bookmarked: true }));
        await waitFor(() => expect(onChange).toHaveBeenCalledWith(true));
        expect(button()).toHaveAttribute('aria-pressed', 'true');
    });

    it('sends DELETE to remove an existing bookmark', async () => {
        const fetchMock = vi.fn(() => respond(200, { bookmarked: false }));
        vi.stubGlobal('fetch', fetchMock);
        wrap(<BookmarkButton slug="acme" bookmarked />);

        await userEvent.click(button());

        await waitFor(() => expect(button()).toHaveAttribute('aria-pressed', 'false'));
        expect(fetchMock).toHaveBeenCalledWith('/products/acme/bookmark', expect.objectContaining({ method: 'DELETE' }));
    });

    it('rolls back and shows a toast when the request fails', async () => {
        vi.stubGlobal('fetch', vi.fn(() => respond(500)));
        wrap(<BookmarkButton slug="acme" bookmarked={false} />);

        await userEvent.click(button());

        await waitFor(() => expect(button()).toHaveAttribute('aria-pressed', 'false'));
        expect(await screen.findByText('Could not update your bookmark')).toBeInTheDocument();
    });

    it('sends guests to the login page without calling the API', async () => {
        authUser = null;
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        wrap(<BookmarkButton slug="acme" bookmarked={false} />);

        await userEvent.click(button());

        expect(visit).toHaveBeenCalledWith('/login');
        expect(fetchMock).not.toHaveBeenCalled();
    });
});
