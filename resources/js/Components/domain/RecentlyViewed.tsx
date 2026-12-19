import { clearRecentlyViewed, getRecentlyViewed, RecentProduct } from '@/lib/recentlyViewed';
import { Link } from '@inertiajs/react';
import { History, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/**
 * A row of the products this visitor opened most recently (stored in their browser).
 * Renders nothing until mounted, so server-rendered HTML and hydration always match,
 * and nothing at all when the list is empty.
 */
export function RecentlyViewed({
    excludeSlug = null,
    limit = 6,
    className = '',
}: {
    excludeSlug?: string | null;
    limit?: number;
    className?: string;
}) {
    const [items, setItems] = useState<RecentProduct[]>([]);

    useEffect(() => {
        setItems(getRecentlyViewed(excludeSlug).slice(0, limit));
    }, [excludeSlug, limit]);

    if (items.length === 0) return null;

    const clear = () => {
        clearRecentlyViewed();
        setItems([]);
    };

    return (
        <section aria-labelledby="recently-viewed-heading" className={className}>
            <div className="mb-3 flex items-center justify-between gap-3">
                <h2
                    id="recently-viewed-heading"
                    className="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-muted-foreground"
                >
                    <History className="h-3.5 w-3.5" aria-hidden="true" />
                    Recently viewed
                </h2>
                <button
                    type="button"
                    onClick={clear}
                    className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground"
                >
                    <X className="h-3.5 w-3.5" aria-hidden="true" />
                    Clear history
                </button>
            </div>
            <ul className="flex gap-3 overflow-x-auto pb-1">
                {items.map((item) => (
                    <li key={item.slug} className="w-56 shrink-0">
                        <Link
                            href={`/products/${item.slug}`}
                            className="flex h-full items-center gap-3 rounded-lg border border-border bg-surface p-3 transition-colors hover:border-primary/40 hover:bg-muted/40"
                        >
                            {item.logo_url ? (
                                <img
                                    src={item.logo_url}
                                    alt=""
                                    className="h-9 w-9 shrink-0 rounded-md border border-border object-cover"
                                    loading="lazy"
                                />
                            ) : (
                                <span
                                    aria-hidden="true"
                                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-[#18181B] text-xs font-bold text-white"
                                >
                                    {item.name.slice(0, 2).toUpperCase()}
                                </span>
                            )}
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-semibold text-foreground">{item.name}</span>
                                {item.tagline && (
                                    <span className="block truncate text-xs text-muted-foreground">{item.tagline}</span>
                                )}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
