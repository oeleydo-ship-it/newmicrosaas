import { Link } from '@inertiajs/react';
import { ArrowBigUp, MessageSquare, MessagesSquare } from 'lucide-react';

export interface TrendingThread {
    id: number;
    title: string;
    href: string;
    score: number;
    comments_count: number;
    topic: { name: string; slug: string } | null;
    last_activity_at: string;
}

const plural = (n: number, one: string, many: string) => `${n.toLocaleString('en-US')} ${n === 1 ? one : many}`;

/** Homepage sidebar list of active forum discussions (ranked server-side by recent activity). */
export function TrendingThreads({ threads }: { threads: TrendingThread[] }) {
    return (
        <section className="p-6" aria-labelledby="trending-threads-heading">
            <div className="mb-4 flex items-center justify-between gap-2">
                <h2 id="trending-threads-heading" className="text-[13.5px] font-semibold text-foreground">
                    Trending Discussions
                </h2>
                <Link href="/forum" className="text-xs font-medium text-primary hover:underline">
                    Forum →
                </Link>
            </div>

            {threads.length === 0 ? (
                <div className="rounded-lg border border-dashed border-border px-4 py-5 text-center">
                    <MessagesSquare className="mx-auto h-5 w-5 text-muted-foreground" aria-hidden="true" />
                    <p className="mt-2 text-xs text-muted-foreground">No active discussions this week.</p>
                    <Link href="/forum/create" className="mt-2 inline-block text-xs font-semibold text-primary hover:underline">
                        Start a discussion
                    </Link>
                </div>
            ) : (
                <ol className="space-y-3.5">
                    {threads.map((thread) => (
                        <li key={thread.id} className="min-w-0">
                            <Link
                                href={thread.href}
                                className="line-clamp-2 text-[13.5px] font-semibold leading-snug text-foreground hover:text-primary"
                            >
                                {thread.title}
                            </Link>
                            <div className="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-muted-foreground">
                                {thread.topic && <span className="truncate">t/{thread.topic.slug}</span>}
                                <span
                                    className="inline-flex items-center gap-0.5 tabular-nums"
                                    aria-label={plural(thread.score, 'vote', 'votes')}
                                    title="Votes"
                                >
                                    <ArrowBigUp className="h-3.5 w-3.5 opacity-70" aria-hidden="true" />
                                    {thread.score.toLocaleString('en-US')}
                                </span>
                                <span
                                    className="inline-flex items-center gap-1 tabular-nums"
                                    aria-label={plural(thread.comments_count, 'reply', 'replies')}
                                    title="Replies"
                                >
                                    <MessageSquare className="h-3 w-3 opacity-70" aria-hidden="true" />
                                    {thread.comments_count.toLocaleString('en-US')}
                                </span>
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
