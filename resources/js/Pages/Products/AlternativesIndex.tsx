import { ToolLinks } from '@/Components/domain/ToolLinks';
import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { Layers } from 'lucide-react';

interface ProductSummary {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    logo_url: string | null;
    categories: { name: string; slug: string }[];
}

interface Props {
    products: { data: ProductSummary[]; links: PaginationLink[]; total: number };
    /** Every tool with its own alternatives page; empty after the first page. */
    tools: { name: string; slug: string }[];
}

export default function AlternativesIndex({ products, tools }: Props) {
    return (
        <PublicLayout>
            <Head title="AI &amp; SaaS Software Alternatives" />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <header className="mb-8">
                    <h1 className="text-3xl font-semibold tracking-tight">Find Alternatives</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Pick any AI SaaS product to browse similar tools matched by category, tags, and features.
                    </p>
                </header>

                {products.data.length === 0 ? (
                    <EmptyState
                        icon={<Layers className="h-6 w-6" aria-hidden="true" />}
                        title="No products listed yet"
                        description="Published products will appear here."
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {products.data.map((p) => (
                            <li key={p.id}>
                                <Card className="flex h-full flex-col justify-between p-4 transition-shadow hover:shadow-md">
                                    <div className="flex items-start gap-3">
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
                                        <div className="min-w-0 flex-1">
                                            <Link
                                                href={`/products/${p.slug}/alternatives`}
                                                className="font-semibold text-foreground hover:underline"
                                            >
                                                {p.name} alternatives
                                            </Link>
                                            {p.tagline && (
                                                <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{p.tagline}</p>
                                            )}
                                        </div>
                                    </div>
                                    {p.categories.length > 0 && (
                                        <div className="mt-3 flex flex-wrap gap-1.5">
                                            {p.categories.slice(0, 2).map((c) => (
                                                <Badge key={c.slug} variant="default">
                                                    {c.name}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination links={products.links} className="mt-6" />

                {tools.length > 0 && (
                    <section aria-labelledby="alternatives-by-tool" className="mt-12 border-t border-border pt-8">
                        <h2 id="alternatives-by-tool" className="text-xl font-semibold tracking-tight">
                            Alternatives by tool
                        </h2>
                        <p className="mb-5 mt-1 text-sm text-muted-foreground">Products in the directory that can replace a tool you already use.</p>
                        <ToolLinks tools={tools} />
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
