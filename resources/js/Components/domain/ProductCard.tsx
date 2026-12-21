import { BookmarkButton } from '@/Components/domain/BookmarkButton';
import { UpvoteButton } from '@/Components/domain/UpvoteButton';
import { Highlight, HighlightRange } from '@/Components/domain/Highlight';
import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Link } from '@inertiajs/react';
import { BadgeCheck, ExternalLink, Star } from 'lucide-react';

export interface ProductCardData {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo_url: string | null;
    pricing_model: string | null;
    starting_price?: string | null;
    affiliate_commission?: string | null;
    last_verified_at?: string | null;
    backlink_verified_at?: string | null;
    dofollow_enabled?: boolean;
    votes_count: number;
    views_count?: number;
    outbound_clicks_count?: number;
    ranking_score?: number;
    viewer_voted?: boolean;
    viewer_bookmarked?: boolean;
    rating_avg: number | null;
    reviews_count: number;
    is_featured: boolean;
    status_badges?: string[];
    indie_tags?: string[];
    alternatives_to?: string[];
    category: { name: string; slug: string } | null;
    website_url?: string | null;
    tags?: { name: string; slug: string }[];
}

function formatVerifiedMonth(iso?: string | null): string | null {
    if (!iso) return null;
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return null;
    return d.toLocaleDateString('en-US', { month: 'short', year: 'numeric', timeZone: 'UTC' });
}

function pricingBadgeLabel(model?: string | null, startingPrice?: string | null): string | null {
    if (startingPrice) return startingPrice;
    if (!model || model === 'unknown') return null;
    if (model === 'lifetime_deal') return 'Lifetime Deal';
    return model.charAt(0).toUpperCase() + model.slice(1);
}

export function ProductCard({ product, highlight }: { product: ProductCardData; highlight?: { name?: HighlightRange[]; tagline?: HighlightRange[] } }) {
    return (
        <Card className="relative flex h-full flex-col gap-3 p-4 transition-shadow hover:shadow-md">
            <div className="flex items-start gap-3">
                {product.logo_url ? (
                    <img src={product.logo_url} alt="" className="h-12 w-12 shrink-0 rounded-md object-cover" loading="lazy" />
                ) : (
                    <div
                        aria-hidden="true"
                        className="flex h-12 w-12 shrink-0 items-center justify-center rounded-md bg-primary-soft text-lg font-semibold text-primary"
                    >
                        {product.name.charAt(0).toUpperCase()}
                    </div>
                )}
                <div className="min-w-0 flex-1">
                    <h3 className="truncate text-base font-semibold leading-tight">
                        <Link href={`/products/${product.slug}`} className="after:absolute after:inset-0 hover:underline">
                            <Highlight text={product.name} ranges={highlight?.name} />
                        </Link>
                    </h3>
                    {product.tagline && <p className="mt-1 line-clamp-2 text-sm text-muted-foreground"><Highlight text={product.tagline} ranges={highlight?.tagline} /></p>}
                </div>
            </div>
            {product.tags && product.tags.length > 0 && (
                <ul className="relative z-10 flex flex-wrap gap-1.5" aria-label="Tags">
                    {product.tags.slice(0, 3).map((t) => (
                        <li key={t.slug}>
                            <Link href={`/products?tag=${encodeURIComponent(t.slug)}`} className="text-xs text-muted-foreground hover:text-foreground hover:underline">
                                #{t.name}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            <div className="mt-auto flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                {product.category && <Badge variant="primary">{product.category.name}</Badge>}
                {pricingBadgeLabel(product.pricing_model, product.starting_price) && (
                    <Badge variant="default">{pricingBadgeLabel(product.pricing_model, product.starting_price)}</Badge>
                )}
                {formatVerifiedMonth(product.last_verified_at) && (
                    <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 dark:text-emerald-400">
                        <BadgeCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        Verified active {formatVerifiedMonth(product.last_verified_at)}
                    </span>
                )}
                {product.is_featured && <Badge variant="warning">Featured</Badge>}
                <span className="ml-auto inline-flex items-center gap-3">
                    {product.rating_avg !== null && (
                        <span className="inline-flex items-center gap-1">
                            <Star className="h-3.5 w-3.5" aria-hidden="true" />
                            <span aria-hidden="true">{product.rating_avg.toFixed(1)}</span>
                            <span className="sr-only">Rated {product.rating_avg.toFixed(1)} out of 5</span>
                        </span>
                    )}
                    {product.reviews_count > 0 && <span>({product.reviews_count})</span>}
                    <BookmarkButton slug={product.slug} bookmarked={product.viewer_bookmarked} />
                    <UpvoteButton slug={product.slug} count={product.votes_count} voted={product.viewer_voted} />
                </span>
            </div>
            {product.website_url && (
                <a
                    href={product.website_url}
                    target="_blank"
                    rel={product.dofollow_enabled ? 'noopener noreferrer' : 'noopener noreferrer nofollow'}
                    className="relative z-10 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                >
                    Visit Website
                    <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                    <span className="sr-only"> (opens in a new tab)</span>
                </a>
            )}
        </Card>
    );
}
