import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Link } from '@inertiajs/react';

export interface SponsoredCard {
    id: number;
    placement_id?: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo_url: string | null;
    category?: { name: string; slug: string } | null;
}

/**
 * Renders active sponsored placements in a dedicated, clearly labeled strip.
 * Never merged into organic rankings; renders nothing when empty or when monetization is disabled.
 */
export function SponsoredSlot({ items = [], className = '' }: { items?: SponsoredCard[]; className?: string }) {
    if (!items || items.length === 0) {
        return null;
    }

    return (
        <aside aria-label="Sponsored placements" className={className}>
            <div className="mb-2 flex items-center justify-between">
                <span className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Sponsored</span>
                <Link href="/pricing#sponsored" className="text-xs text-muted-foreground hover:text-foreground">
                    Advertise here
                </Link>
            </div>
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {items.map((item) => (
                    <li key={item.placement_id ?? item.id}>
                        <Card className="flex h-full items-start gap-3 border-primary/30 bg-primary-soft/20 p-4 transition-shadow hover:shadow-md">
                            {item.logo_url ? (
                                <img loading="lazy" src={item.logo_url} alt="" className="h-10 w-10 shrink-0 rounded-md object-cover" />
                            ) : (
                                <div
                                    aria-hidden="true"
                                    className="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-primary-soft text-sm font-semibold text-primary"
                                >
                                    {item.name.charAt(0).toUpperCase()}
                                </div>
                            )}
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={`/products/${item.slug}`} className="font-semibold text-foreground hover:underline">
                                        {item.name}
                                    </Link>
                                    <Badge variant="default">Sponsored</Badge>
                                </div>
                                {item.tagline && (
                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{item.tagline}</p>
                                )}
                            </div>
                        </Card>
                    </li>
                ))}
            </ul>
        </aside>
    );
}
