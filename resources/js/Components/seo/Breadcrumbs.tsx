import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

export interface Crumb {
    name: string;
    url: string;
}

/**
 * Visible breadcrumb trail. Fed from the same `seo.breadcrumbs` list the server turns into BreadcrumbList
 * JSON-LD, so the markup and the structured data always match. The last item is the current page.
 */
export default function Breadcrumbs({ items, className = '' }: { items: Crumb[] | undefined; className?: string }) {
    if (!items || items.length < 2) return null;

    return (
        <nav aria-label="Breadcrumb" className={className}>
            <ol className="flex flex-wrap items-center gap-1 text-xs text-muted-foreground">
                {items.map((item, i) => {
                    const last = i === items.length - 1;
                    return (
                        <li key={item.url} className="inline-flex min-w-0 items-center gap-1">
                            {last ? (
                                <span aria-current="page" className="max-w-[16rem] truncate text-foreground/80">
                                    {item.name}
                                </span>
                            ) : (
                                <>
                                    <Link href={item.url} className="hover:text-foreground hover:underline">
                                        {item.name}
                                    </Link>
                                    <ChevronRight className="h-3 w-3 shrink-0" aria-hidden="true" />
                                </>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
