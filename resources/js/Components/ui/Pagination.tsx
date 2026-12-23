import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

/** Link shape of a Laravel paginator (`links` array). */
export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

/** Laravel labels may contain HTML entities (e.g. "&laquo;"); render them as plain text, never as markup. */
const entities: Record<string, string> = { '&laquo;': '\u00ab', '&raquo;': '\u00bb', '&hellip;': '\u2026', '&amp;': '&', '&nbsp;': ' ' };
function plainLabel(label: string): string {
    return label.replace(/&[a-z]+;/gi, (m) => entities[m.toLowerCase()] ?? '').replace(/[<>]/g, '');
}

const base = 'inline-flex h-9 min-w-9 items-center justify-center rounded-md px-3 text-sm font-medium';

export function Pagination({
    links,
    className,
    preserveScroll = true,
}: {
    links: PaginationLink[];
    className?: string;
    /** false lets the browser jump to the link's #fragment (or the top of the page). */
    preserveScroll?: boolean;
}) {
    if (links.length <= 3) return null;

    return (
        <nav aria-label="Pagination" className={cn('flex flex-wrap items-center justify-center gap-1', className)}>
            {links.map((link, i) => {
                const isPrev = i === 0;
                const isNext = i === links.length - 1;
                const label = isPrev ? 'Previous page' : isNext ? 'Next page' : `Page ${link.label}`;
                const content = isPrev ? (
                    <ChevronLeft className="h-4 w-4" aria-hidden="true" />
                ) : isNext ? (
                    <ChevronRight className="h-4 w-4" aria-hidden="true" />
                ) : (
                    <span>{plainLabel(link.label)}</span>
                );

                if (!link.url) {
                    return (
                        <span key={i} aria-label={label} aria-disabled="true" className={cn(base, 'text-muted-foreground/50')}>
                            {content}
                        </span>
                    );
                }

                return (
                    <Link
                        key={i}
                        href={link.url}
                        preserveScroll={preserveScroll}
                        aria-label={label}
                        aria-current={link.active ? 'page' : undefined}
                        className={cn(
                            base,
                            link.active ? 'bg-primary text-primary-foreground' : 'text-foreground hover:bg-muted',
                        )}
                    >
                        {content}
                    </Link>
                );
            })}
        </nav>
    );
}
