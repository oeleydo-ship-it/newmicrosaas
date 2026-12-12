import { useToast } from '@/Components/ui/Toast';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { ArrowBigUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export interface VoteState {
    voted: boolean;
    count: number;
}

function xsrfToken(): string {
    const match = typeof document !== 'undefined' ? document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) : null;
    return match ? decodeURIComponent(match[1]) : '';
}

async function sendVote(slug: string, voted: boolean): Promise<VoteState> {
    const response = await fetch(`/products/${encodeURIComponent(slug)}/vote`, {
        method: voted ? 'POST' : 'DELETE',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
    });
    if (!response.ok) {
        throw Object.assign(new Error(`Vote failed (${response.status})`), { status: response.status });
    }
    return (await response.json()) as VoteState;
}

/**
 * Optimistic upvote toggle. The count and state flip immediately; a failed request rolls both back and shows a toast.
 * Guests are sent to the login page. Clicks while a request is in flight are ignored (the server is idempotent anyway).
 */
export function UpvoteButton({
    slug,
    count: initialCount,
    voted: initialVoted = false,
    size = 'sm',
    className,
}: {
    slug: string;
    count: number;
    voted?: boolean;
    size?: 'sm' | 'lg';
    className?: string;
}) {
    const { auth } = usePage<PageProps>().props;
    const { toast } = useToast();
    const [state, setState] = useState<VoteState>({ voted: initialVoted, count: initialCount });
    const [pending, setPending] = useState(false);
    const inFlight = useRef(false);

    useEffect(() => {
        if (!inFlight.current) setState({ voted: initialVoted, count: initialCount });
    }, [initialVoted, initialCount]);

    async function onClick() {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (inFlight.current) return;

        const previous = state;
        const wanted = !previous.voted;
        inFlight.current = true;
        setPending(true);
        setState({ voted: wanted, count: Math.max(0, previous.count + (wanted ? 1 : -1)) });

        try {
            setState(await sendVote(slug, wanted));
        } catch (error) {
            setState(previous);
            if ((error as { status?: number }).status === 401) {
                router.visit('/login');
            } else {
                toast({
                    variant: 'destructive',
                    title: 'Could not save your vote',
                    description: (error as { status?: number }).status === 429 ? 'You are voting too fast. Please try again in a minute.' : 'Please try again.',
                });
            }
        } finally {
            inFlight.current = false;
            setPending(false);
        }
    }

    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={state.voted}
            aria-busy={pending}
            aria-label={`${state.voted ? 'Remove upvote' : 'Upvote'} (${state.count} ${state.count === 1 ? 'vote' : 'votes'})`}
            className={cn(
                'relative z-10 inline-flex items-center gap-1 rounded-md border font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                size === 'lg' ? 'h-11 px-4 text-base' : 'h-8 px-2 text-xs',
                state.voted ? 'border-primary bg-primary-soft text-primary' : 'border-border bg-surface text-muted-foreground hover:bg-muted hover:text-foreground',
                className,
            )}
        >
            <ArrowBigUp className={size === 'lg' ? 'h-5 w-5' : 'h-4 w-4'} fill={state.voted ? 'currentColor' : 'none'} aria-hidden="true" />
            <span aria-hidden="true">{state.count}</span>
        </button>
    );
}
