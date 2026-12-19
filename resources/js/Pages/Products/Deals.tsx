import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Sparkles } from 'lucide-react';
import { useState } from 'react';

interface DealItem {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo_url: string | null;
    website_url: string | null;
    pricing_model: string | null;
    starting_price?: string | null;
    promo_code: string | null;
    promo_description: string | null;
    category: { name: string; slug: string } | null;
}

interface Props {
    deals: { data: DealItem[]; links: PaginationLink[]; total: number };
}

export default function Deals({ deals }: Props) {
    const [copiedId, setCopiedId] = useState<number | null>(null);

    const copyCode = (id: number, code: string) => {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(code);
            setCopiedId(id);
            setTimeout(() => setCopiedId((cur) => (cur === id ? null : cur)), 2000);
        }
    };

    return (
        <PublicLayout>
            <Head title="Deals & Perks — Micro-SaaS Discounts & Promo Codes">
                <meta head-key="description"
                    name="description"
                    content="Exclusive indie micro-SaaS promo codes, lifetime deals, and founder discounts verified on NewMicroSaaS."
                />
            </Head>

            <div className="mx-auto max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <header className="mb-8 flex flex-wrap items-end justify-between gap-4 border-b border-border pb-6">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Deals &amp; Perks</h1>
                        <p className="mt-2 max-w-2xl text-sm text-muted-foreground">
                            Exclusive promo codes, startup discounts, and lifetime deals directly from indie founders.
                        </p>
                    </div>
                    <Button asChild variant="secondary">
                        <Link href="/submit">List your deal</Link>
                    </Button>
                </header>

                {deals.data.length === 0 ? (
                    <EmptyState
                        icon={<Sparkles className="h-6 w-6" aria-hidden="true" />}
                        title="No active deals yet"
                        description="Founders can add a promo code or perk when submitting or editing their product listing."
                        action={
                            <Button asChild>
                                <Link href="/submit">Submit a product with a deal</Link>
                            </Button>
                        }
                    />
                ) : (
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <h2 className="sr-only">Current deals and perks</h2>
                        {deals.data.map((deal) => (
                            <Card key={deal.id} className="flex h-full flex-col gap-4 p-5">
                                <div className="flex items-start gap-3">
                                    {deal.logo_url ? (
                                        <img src={deal.logo_url} alt="" loading="lazy" className="h-12 w-12 shrink-0 rounded-lg object-cover" />
                                    ) : (
                                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-lg font-semibold text-primary">
                                            {deal.name.charAt(0).toUpperCase()}
                                        </div>
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/products/${deal.slug}`} className="font-semibold text-foreground hover:text-primary hover:underline">
                                            {deal.name}
                                        </Link>
                                        {deal.tagline && <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{deal.tagline}</p>}
                                    </div>
                                </div>

                                {deal.promo_description && (
                                    <p className="rounded-lg border border-primary/20 bg-primary-soft/60 px-3 py-2 text-sm font-medium text-foreground">
                                        {deal.promo_description}
                                    </p>
                                )}

                                <div className="mt-auto flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-border">
                                    {deal.promo_code ? (
                                        <button
                                            type="button"
                                            onClick={() => copyCode(deal.id, deal.promo_code!)}
                                            className="inline-flex items-center gap-1.5 rounded-md border border-dashed border-primary bg-surface px-3 py-1.5 font-mono text-xs font-bold text-primary hover:bg-primary-soft"
                                        >
                                            {copiedId === deal.id ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                                            {copiedId === deal.id ? 'Copied!' : deal.promo_code}
                                        </button>
                                    ) : (
                                        <Badge variant="primary">Special Perk</Badge>
                                    )}
                                    <Link
                                        href={`/products/${deal.slug}`}
                                        className="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                                    >
                                        View deal
                                        <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                    </Link>
                                </div>
                            </Card>
                        ))}
                    </div>
                )}

                <Pagination links={deals.links} className="mt-8" />
            </div>
        </PublicLayout>
    );
}
