import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { ExternalLink, Star } from 'lucide-react';

interface ComparedProduct {
    id: number;
    name: string;
    slug: string;
    tagline: string;
    logo_url: string | null;
    website_url: string | null;
    pricing_model: string;
    product_type: string;
    votes_count: number;
    rating_avg: number | null;
    reviews_count: number;
    categories: { name: string; slug: string }[];
    tags: { name: string; slug: string }[];
    features: { id: number; title: string }[];
}

interface Props {
    products: ComparedProduct[];
    seo: { title: string; canonical: string };
}

export default function CompareShow({ products, seo }: Props) {
    const title = products.map((p) => p.name).join(' vs ');

    return (
        <PublicLayout>
            <Head title={seo.title}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
            </Head>
            <div className="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
                <header className="mb-8 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">Side-by-side comparison</p>
                    </div>
                    <Button asChild variant="secondary">
                        <Link href="/compare">Compare other products</Link>
                    </Button>
                </header>

                <Card className="overflow-x-auto">
                    <table className="w-full min-w-[640px] border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-border">
                                <th className="w-40 p-4 font-semibold text-muted-foreground">Attribute</th>
                                {products.map((p) => (
                                    <th key={p.id} className="p-4 align-top">
                                        <div className="flex items-center gap-3">
                                            {p.logo_url ? (
                                                <img loading="lazy" src={p.logo_url} alt="" className="h-10 w-10 shrink-0 rounded-md object-cover" />
                                            ) : (
                                                <div
                                                    aria-hidden="true"
                                                    className="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-primary-soft text-sm font-semibold text-primary"
                                                >
                                                    {p.name.charAt(0).toUpperCase()}
                                                </div>
                                            )}
                                            <div>
                                                <Link href={`/products/${p.slug}`} className="text-base font-semibold hover:underline">
                                                    {p.name}
                                                </Link>
                                                {p.website_url && (
                                                    <a
                                                        href={p.website_url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="mt-0.5 flex items-center gap-1 text-xs font-normal text-primary hover:underline"
                                                    >
                                                        Visit
                                                        <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                                    </a>
                                                )}
                                            </div>
                                        </div>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Tagline</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4">
                                        {p.tagline}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Pricing</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4 font-medium">
                                        {p.pricing_model}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Product type</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4">
                                        {p.product_type}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Rating</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4">
                                        {p.rating_avg !== null ? (
                                            <span className="inline-flex items-center gap-1 font-medium">
                                                <Star className="h-4 w-4 fill-amber-400 text-amber-400" aria-hidden="true" />
                                                {p.rating_avg.toFixed(1)} ({p.reviews_count})
                                            </span>
                                        ) : (
                                            <span className="text-muted-foreground">No ratings yet</span>
                                        )}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Upvotes</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4 font-medium">
                                        {p.votes_count}
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Categories</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4">
                                        <div className="flex flex-wrap gap-1.5">
                                            {p.categories.length > 0 ? (
                                                p.categories.map((c) => (
                                                    <Badge key={c.slug} variant="default">
                                                        {c.name}
                                                    </Badge>
                                                ))
                                            ) : (
                                                <span className="text-muted-foreground">Unknown</span>
                                            )}
                                        </div>
                                    </td>
                                ))}
                            </tr>
                            <tr>
                                <th className="p-4 font-medium text-muted-foreground">Features</th>
                                {products.map((p) => (
                                    <td key={p.id} className="p-4 align-top">
                                        {p.features.length > 0 ? (
                                            <ul className="list-disc space-y-1 pl-4">
                                                {p.features.map((f) => (
                                                    <li key={f.id}>{f.title}</li>
                                                ))}
                                            </ul>
                                        ) : (
                                            <span className="text-muted-foreground">Unknown</span>
                                        )}
                                    </td>
                                ))}
                            </tr>
                        </tbody>
                    </table>
                </Card>
            </div>
        </PublicLayout>
    );
}
