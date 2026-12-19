import { TrendingThread, TrendingThreads } from '@/Components/domain/TrendingThreads';
import { render, screen, within } from '@testing-library/react';
import { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

const thread = (id: number, over: Partial<TrendingThread> = {}): TrendingThread => ({
    id,
    title: `Thread ${id}`,
    href: `/forum/thread-${id}`,
    score: 3,
    comments_count: 2,
    topic: { name: 'General', slug: 'general' },
    last_activity_at: '2026-12-19T10:00:00Z',
    ...over,
});

describe('TrendingThreads', () => {
    it('lists each thread with a link, vote count and reply count', () => {
        render(<TrendingThreads threads={[thread(1, { score: 12, comments_count: 1 }), thread(2, { topic: null })]} />);

        const items = screen.getAllByRole('listitem');
        expect(items).toHaveLength(2);
        expect(within(items[0]).getByRole('link', { name: 'Thread 1' })).toHaveAttribute('href', '/forum/thread-1');
        expect(within(items[0]).getByLabelText('12 votes')).toBeInTheDocument();
        expect(within(items[0]).getByLabelText('1 reply')).toBeInTheDocument();
        expect(within(items[0]).getByText('t/general')).toBeInTheDocument();
        expect(within(items[1]).queryByText(/^t\//)).not.toBeInTheDocument();
    });

    it('shows an empty state that invites a new discussion', () => {
        render(<TrendingThreads threads={[]} />);

        expect(screen.queryByRole('list')).not.toBeInTheDocument();
        expect(screen.getByText('No active discussions this week.')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Start a discussion' })).toHaveAttribute('href', '/forum/create');
    });

    it('renders titles as text, never as HTML', () => {
        render(<TrendingThreads threads={[thread(3, { title: '<img src=x onerror=alert(1)>' })]} />);

        expect(screen.getByRole('link', { name: '<img src=x onerror=alert(1)>' })).toBeInTheDocument();
        expect(document.querySelector('img')).toBeNull();
    });
});
