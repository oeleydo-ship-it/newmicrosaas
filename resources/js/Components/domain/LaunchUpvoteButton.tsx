import { useToast } from '@/Components/ui/Toast';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { ChevronUp } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

function xsrfToken(): string {
    const match = typeof document !== 'undefined' ? document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) : null;
    return match ? decodeURIComponent(match[1]) : '';
}

async function sendLaunchVote(slug: string, voted: boolean): Promise<{ voted: boolean; count: number }> {
    const response = await fetch(`/launches/${encodeURIComponent(slug)}/vote`, {
        method: voted ? 'POST' : 'DELETE',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
    });
    if (!response.ok) {
        throw Object.assign(new Error(`Launch vote failed (${response.status})`), { status: response.status });
    }
    return (await response.json()) as { voted: boolean; count: number };
}

/**
 * Optimistic launch upvote toggle (separate from product upvotes).
 * Only interactive while the launch is `live`; otherwise renders a static vote count badge.
 */
export function LaunchUpvoteButton({
    slug,
    count,
    voted = false,
    disabled = false,
    className,
}: {
    slug: string;
    count: number;
    voted?: boolean;
    disabled?: boolean;
    className?: string;
}) {
    const { auth } = usePage<PageProps>().props;
    const { toast } = useToast();
    const [state, setState] = useState({ voted, count });
    const [pending, setPending] = useState(false);
    const inFlight = useRef(false);

    useEffect(() => {
        if (!inFlight.current) setState({ voted, count });
    }, [voted, count]);

    async function onClick() {
        if (disabled) return;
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
            setState(await sendLaunchVote(slug, wanted));
        } catch (error) {
            setState(previous);
            const status = (error as { status?: number }).status;
            if (status === 401) {
                router.visit('/login');
            } else {
                toast({
                    variant: 'destructive',
                    title: 'Could not save your launch vote',
                    description:
                        status === 429
                            ? 'You are voting too fast. Please try again in a minute.'
                            : status === 422
                              ? 'Voting is only open while a launch is live.'
                              : 'Please try again.',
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
            disabled={disabled}
            onClick={onClick}
            aria-pressed={state.voted}
            aria-busy={pending}
            aria-label={`${state.voted ? 'Remove launch upvote' : 'Upvote launch'} (${state.count} ${state.count === 1 ? 'vote' : 'votes'})`}
            className={cn(
                'inline-flex flex-col items-center justify-center rounded-md border px-3.5 py-2 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                disabled
                    ? 'cursor-default border-border bg-muted/50 text-muted-foreground'
                    : state.voted
                      ? 'border-primary bg-primary-soft text-primary'
                      : 'border-border bg-surface text-foreground hover:bg-muted',
                className,
            )}
        >
            <ChevronUp className="h-4 w-4" aria-hidden="true" />
            <span>{state.count}</span>
        </button>
    );
}
