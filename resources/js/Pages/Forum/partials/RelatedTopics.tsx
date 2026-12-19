import { Link } from '@inertiajs/react';
import { ArrowUp, MessageCircle } from 'lucide-react';
import { useId } from 'react';

export interface RelatedLinks {
    threads: { title: string; href: string; score: number; comments_count: number }[];
    hubs: { label: string; href: string }[];
    author: {
        name: string;
        username: string | null;
        products: { name: string; href: string; tagline: string | null; logo_url: string | null }[];
    };
}

/** "Related topics & hubs" for a thread: same-topic threads, hub pages and the author's published products. */
export default function RelatedTopics({ related, className = '' }: { related: RelatedLinks; className?: string }) {
    const { threads, hubs, author } = related;
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className={`rounded-2xl bg-muted/50 p-4 ${className}`}>
            <h2 id={headingId} className="mb-3 text-xs font-semibold uppercase tracking-widest text-muted-foreground">
                Related topics &amp; hubs
            </h2>

            {threads.length > 0 && (
                <ul className="space-y-2.5">
                    {threads.map((t) => (
                        <li key={t.href}>
                            <Link href={t.href} className="block text-sm font-medium leading-snug text-foreground hover:text-primary hover:underline">
                                {t.title}
                            </Link>
                            <p className="mt-0.5 flex items-center gap-3 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1" aria-label={`${t.score} ${t.score === 1 ? 'vote' : 'votes'}`}>
                                    <ArrowUp className="h-3 w-3" aria-hidden="true" />
                                    {t.score}
                                </span>
                                <span
                                    className="inline-flex items-center gap-1"
                                    aria-label={`${t.comments_count} ${t.comments_count === 1 ? 'reply' : 'replies'}`}
                                >
                                    <MessageCircle className="h-3 w-3" aria-hidden="true" />
                                    {t.comments_count}
                                </span>
                            </p>
                        </li>
                    ))}
                </ul>
            )}

            {hubs.length > 0 && (
                <ul className={`flex flex-wrap gap-1.5 ${threads.length > 0 ? 'mt-4 border-t border-border pt-3' : ''}`}>
                    {hubs.map((h) => (
                        <li key={h.href}>
                            <Link
                                href={h.href}
                                className="inline-flex rounded-full border border-border bg-background px-2.5 py-1 text-xs font-medium hover:border-primary/40 hover:text-primary"
                            >
                                {h.label}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            {author.products.length > 0 && (
                <div className="mt-4 border-t border-border pt-3">
                    <h3 className="text-xs font-semibold text-foreground">
                        Built by{' '}
                        {author.username ? (
                            <Link href={`/u/${author.username}`} className="hover:underline">
                                {author.name}
                            </Link>
                        ) : (
                            author.name
                        )}
                    </h3>
                    <ul className="mt-2 space-y-2">
                        {author.products.map((p) => (
                            <li key={p.href}>
                                <Link href={p.href} className="flex items-center gap-2 rounded-lg hover:bg-muted">
                                    {p.logo_url ? (
                                        <img src={p.logo_url} alt={`${p.name} logo`} loading="lazy" className="h-7 w-7 shrink-0 rounded-md border border-border object-cover" />
                                    ) : (
                                        <span className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-primary/10 text-xs font-bold text-primary" aria-hidden="true">
                                            {p.name.slice(0, 1)}
                                        </span>
                                    )}
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium">{p.name}</span>
                                        {p.tagline && <span className="block truncate text-xs text-muted-foreground">{p.tagline}</span>}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
