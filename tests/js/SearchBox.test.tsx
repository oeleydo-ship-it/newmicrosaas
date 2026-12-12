import { SearchBox } from '@/Components/domain/SearchBox';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const get = vi.fn();
const visit = vi.fn();
let authUser: { id: number } | null = null;

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { auth: { user: authUser } } }),
    router: { get: (...a: unknown[]) => get(...a), visit: (...a: unknown[]) => visit(...a) },
}));

const suggestion = { name: 'Acme AI', slug: 'acme-ai', tagline: 'Does things', category: 'Writing', highlight: { name: [] } };

beforeEach(() => {
    get.mockReset();
    visit.mockReset();
    authUser = null;
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ suggestions: [suggestion] }) })));
});
afterEach(() => vi.useRealTimers());

describe('SearchBox', () => {
    it('is a labelled search combobox', () => {
        render(<SearchBox />);
        expect(screen.getByRole('search', { name: 'Search products' })).toBeInTheDocument();
        expect(screen.getByRole('combobox')).toHaveAttribute('aria-expanded', 'false');
    });

    it('does not request suggestions below two characters', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        render(<SearchBox />);
        await userEvent.type(screen.getByRole('combobox'), 'a');
        await act(() => vi.advanceTimersByTimeAsync(500));
        expect(fetch).not.toHaveBeenCalled();
    });

    it('debounces, then shows suggestions plus a "search for" option', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        render(<SearchBox />);
        await userEvent.type(screen.getByRole('combobox'), 'ac');
        expect(fetch).not.toHaveBeenCalled(); // inside the 200ms debounce window
        await act(() => vi.advanceTimersByTimeAsync(300));

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(vi.mocked(fetch).mock.calls[0][0]).toBe('/search/suggest?q=ac');
        expect(await screen.findByRole('listbox')).toBeInTheDocument();
        expect(screen.getAllByRole('option')).toHaveLength(2);
        expect(screen.getByRole('combobox')).toHaveAttribute('aria-expanded', 'true');
    });

    it('submits the trimmed query to /search', async () => {
        render(<SearchBox submitLabel="Search" />);
        await userEvent.type(screen.getByRole('combobox'), '  email tools  {Enter}');
        expect(get).toHaveBeenCalledWith('/search', { q: 'email tools' });
    });

    it('navigates to the product when a suggestion is chosen with the keyboard', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        render(<SearchBox />);
        const input = screen.getByRole('combobox');
        await userEvent.type(input, 'ac');
        await act(() => vi.advanceTimersByTimeAsync(300));
        await screen.findByRole('listbox');

        await userEvent.keyboard('{ArrowDown}{Enter}');

        expect(visit).toHaveBeenCalledWith('/products/acme-ai');
    });
});
