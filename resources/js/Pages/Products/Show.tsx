import { label } from '@/Components/domain/FilterSidebar';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { BookmarkButton } from '@/Components/domain/BookmarkButton';
import { UpvoteButton } from '@/Components/domain/UpvoteButton';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Reviews, ReviewsProps } from './partials/Reviews';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { ExternalLink, Star } from 'lucide-react';
import { ReactNode } from 'react';

interface ProductDetail extends ProductCardData {
    description: string | null;
    product_type: string;
    published_at: string | null;
    created_at: string | null;
    categories: { name: string; slug: string }[];
    tags: { name: string; slug: string }[];
    features: { id: number; title: string; description: string | null }[];
    images: { id: number; url: string | null; alt: string | null }[];
    links: { id: number; label: string; url: string; type: string | null }[];
    owner: { username: string; name: string } | null;
    viewer_bookmarked?: boolean;
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC' }) : null);

function Section({ id, title, children }: { id: string; title: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="py-6">
            <h2 id={id} className="mb-3 text-xl font-semibold tracking-tight">
                {title}
            </h2>
            {children}
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="rounded-md border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">{children}</p>;
}

function Row({ term, children }: { term: string; children: ReactNode }) {
    return (
        <div className="flex justify-between gap-4 py-2 text-sm">
            <dt className="text-muted-foreground">{term}</dt>
            <dd className="text-right font-medium">{children}</dd>
        </div>
    );
}

function hostname(url: string): string {
    try {
        return new URL(url).hostname;
    } catch {
        return url;
    }
}

const socialTypes = ['twitter', 'x', 'linkedin', 'github', 'facebook', 'youtube', 'discord'];

interface ShowProps {
    product: ProductDetail;
    similar: ProductCardData[];
    seo: {
        title?: string;
        description?: string;
        canonical: string;
        robots?: string;
        og?: { title: string; description: string; url: string; type: string; image?: string };
    };
    structured_data: Record<string, unknown>;
    reviews: ReviewsProps['reviews'];
    my_review: ReviewsProps['myReview'];
    review_summary: ReviewsProps['summary'];
    review_viewer: ReviewsProps['viewer'];
}

/** JSON-LD must not be able to close its own <script> element. */
const jsonLd = (data: Record<string, unknown>) => JSON.stringify(data).replace(/</g, '\\u003c');

export default function Show({ product, similar, seo, structured_data, reviews, my_review, review_summary, review_viewer }: ShowProps) {
    const social = product.links.filter((l) => l.type && socialTypes.includes(l.type.toLowerCase()));
    const other = product.links.filter((l) => !social.includes(l));
    const pricing = product.pricing_model ? label(product.pricing_model) : 'Unknown';

    return (
        <PublicLayout>
            <Head title={seo.title ?? product.name}>
                <link rel="canonical" href={seo.canonical} />
                {(seo.description ?? product.tagline) && <meta name="description" content={seo.description ?? product.tagline ?? ''} />}
                {seo.og && (
                    <>
                        <meta property="og:title" content={seo.og.title} />
                        <meta property="og:description" content={seo.og.description} />
                        <meta property="og:url" content={seo.og.url} />
                        <meta property="og:type" content={seo.og.type} />
                        {seo.og.image && <meta property="og:image" content={seo.og.image} />}
                    </>
                )}
                <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(structured_data) }} />
            </Head>
            <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-start">
                    {product.logo_url ? (
                        <img src={product.logo_url} alt="" className="h-20 w-20 shrink-0 rounded-lg object-cover" />
                    ) : (
                        <div aria-hidden="true" className="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-3xl font-semibold text-primary">
                            {product.name.charAt(0).toUpperCase()}
                        </div>
                    )}
                    <div className="min-w-0 flex-1">
                        <h1 className="text-3xl font-semibold tracking-tight">{product.name}</h1>
                        {product.tagline && <p className="mt-1 text-lg text-muted-foreground">{product.tagline}</p>}
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            {product.categories.map((c) => (
                                <Link key={c.slug} href={`/categories/${c.slug}`}>
                                    <Badge variant="primary">{c.name}</Badge>
                                </Link>
                            ))}
                            <span className="inline-flex items-center gap-1 text-sm text-muted-foreground">
                                <Star className="h-4 w-4" aria-hidden="true" />
                                {product.rating_avg !== null ? `${product.rating_avg.toFixed(1)} (${product.reviews_count} reviews)` : 'No ratings yet'}
                            </span>
                        </div>
                    </div>
                    <BookmarkButton slug={product.slug} bookmarked={product.viewer_bookmarked} size="lg" />
                    <UpvoteButton slug={product.slug} count={product.votes_count} voted={product.viewer_voted} size="lg" />
                    {product.website_url && (
                        <Button asChild size="lg">
                            <a href={`/go/${encodeURIComponent(product.slug)}`} target="_blank" rel="noopener noreferrer nofollow">
                                Visit Website
                                <ExternalLink className="h-4 w-4" aria-hidden="true" />
                                <span className="sr-only"> (opens in a new tab)</span>
                            </a>
                        </Button>
                    )}
                </header>

                <div className="mt-8 grid gap-8 lg:grid-cols-[1fr_20rem]">
                    <div className="divide-y divide-border">
                        <Section id="overview" title="Overview">
                            {product.description ? <p className="whitespace-pre-line text-foreground">{product.description}</p> : <Empty>No description has been provided yet.</Empty>}
                        </Section>

                        <Section id="screenshots" title="Screenshots">
                            {product.images.filter((i) => i.url).length === 0 ? (
                                <Empty>No screenshots yet.</Empty>
                            ) : (
                                <ul className="grid gap-3 sm:grid-cols-2">
                                    {product.images.map(
                                        (i) =>
                                            i.url && (
                                                <li key={i.id}>
                                                    <img src={i.url} alt={i.alt ?? `${product.name} screenshot`} loading="lazy" className="w-full rounded-md border border-border" />
                                                </li>
                                            ),
                                    )}
                                </ul>
                            )}
                        </Section>

                        <Section id="features" title="Key features">
                            {product.features.length === 0 ? (
                                <Empty>No features listed yet.</Empty>
                            ) : (
                                <ul className="space-y-3">
                                    {product.features.map((f) => (
                                        <li key={f.id}>
                                            <p className="font-medium">{f.title}</p>
                                            {f.description && <p className="text-sm text-muted-foreground">{f.description}</p>}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Section>

                        <Section id="use-cases" title="Use cases">
                            <Empty>Use cases have not been added yet.</Empty>
                        </Section>

                        <Section id="pricing" title="Pricing">
                            <p className="text-sm">
                                Pricing model: <span className="font-medium">{pricing}</span>
                            </p>
                            {product.pricing_model === 'unknown' && <p className="mt-1 text-sm text-muted-foreground">Detailed pricing has not been provided. Check the product website.</p>}
                        </Section>

                        <Section id="audience" title="Target audience">
                            <Empty>Target audience has not been specified yet.</Empty>
                        </Section>

                        <Section id="integrations" title="Integrations">
                            <Empty>No integrations listed yet.</Empty>
                        </Section>

                        <Section id="alternatives" title="Alternatives">
                            <Empty>Alternatives are coming soon. See similar products below.</Empty>
                        </Section>

                        <Section id="reviews" title="Reviews">
                            <Reviews slug={product.slug} reviews={reviews} myReview={my_review} summary={review_summary} viewer={review_viewer} />
                        </Section>

                        <Section id="discussions" title="Community discussions">
                            <Empty>Community discussions are coming soon.</Empty>
                        </Section>

                        <Section id="updates" title="Product updates">
                            <Empty>No product updates have been posted yet.</Empty>
                        </Section>

                        <Section id="faq" title="FAQ">
                            <Empty>No frequently asked questions yet.</Empty>
                        </Section>
                    </div>

                    <aside aria-label="Product details" className="space-y-4">
                        <Card className="p-4">
                            <dl className="divide-y divide-border">
                                <Row term="Website">
                                    {product.website_url ? (
                                        <a href={product.website_url} target="_blank" rel="noopener noreferrer nofollow" className="text-primary hover:underline">
                                            {hostname(product.website_url)}
                                        </a>
                                    ) : (
                                        <span className="text-muted-foreground">Not provided</span>
                                    )}
                                </Row>
                                <Row term="Owner">{product.owner ? <Link href={`/u/${product.owner.username}`} className="text-primary hover:underline">{product.owner.name}</Link> : <span className="text-muted-foreground">Not listed</span>}</Row>
                                <Row term="Date added">{date(product.created_at) ?? 'Unknown'}</Row>
                                <Row term="Launch date">{date(product.published_at) ?? 'Unknown'}</Row>
                                <Row term="Pricing model">{pricing}</Row>
                                <Row term="Product type">{label(product.product_type)}</Row>
                                <Row term="Supported platforms">
                                    <span className="text-muted-foreground">Not specified</span>
                                </Row>
                            </dl>
                        </Card>
                        <Card className="p-4">
                            <h2 className="mb-2 text-sm font-semibold">Social links</h2>
                            {social.length === 0 ? (
                                <p className="text-sm text-muted-foreground">No social links yet.</p>
                            ) : (
                                <ul className="space-y-1 text-sm">
                                    {social.map((l) => (
                                        <li key={l.id}>
                                            <a href={l.url} target="_blank" rel="noopener noreferrer nofollow" className="text-primary hover:underline">
                                                {l.label}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {other.length > 0 && (
                                <>
                                    <h2 className="mb-2 mt-4 text-sm font-semibold">More links</h2>
                                    <ul className="space-y-1 text-sm">
                                        {other.map((l) => (
                                            <li key={l.id}>
                                                <a href={l.url} target="_blank" rel="noopener noreferrer nofollow" className="text-primary hover:underline">
                                                    {l.label}
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </Card>
                        <Card className="p-4">
                            <h2 className="mb-2 text-sm font-semibold">Related categories</h2>
                            {product.categories.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Not categorized yet.</p>
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    {product.categories.map((c) => (
                                        <Link key={c.slug} href={`/categories/${c.slug}`}>
                                            <Badge variant="outline">{c.name}</Badge>
                                        </Link>
                                    ))}
                                </div>
                            )}
                            {product.tags.length > 0 && (
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {product.tags.map((t) => (
                                        <Link key={t.slug} href={`/products?tag=${encodeURIComponent(t.slug)}`} className="text-xs text-muted-foreground hover:underline">
                                            #{t.name}
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </Card>
                        {!product.owner && (
                            <Card className="p-4">
                                <h2 className="mb-1 text-sm font-semibold">Are you the maker?</h2>
                                <p className="mb-3 text-xs text-muted-foreground">
                                    Verify domain ownership to respond to reviews and schedule launches.
                                </p>
                                <Button asChild size="sm" variant="secondary" className="w-full">
                                    <Link href={`/products/${product.slug}/claim`}>Claim this product</Link>
                                </Button>
                            </Card>
                        )}
                    </aside>
                </div>

                <section aria-labelledby="similar" className="mt-10">
                    <h2 id="similar" className="mb-4 text-2xl font-semibold tracking-tight">
                        Similar products
                    </h2>
                    {similar.length === 0 ? (
                        <Empty>No similar products yet.</Empty>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {similar.map((p) => (
                                <li key={p.id}>
                                    <ProductCard product={p} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
