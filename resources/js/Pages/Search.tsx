import { DirectoryFilters, DirectoryOptions, FilterSidebar } from '@/Components/domain/FilterSidebar';
import { HighlightRange } from '@/Components/domain/Highlight';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { SearchBox } from '@/Components/domain/SearchBox';
import { Paginated, Seo } from '@/Components/domain/ProductListing';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Clock, SearchX, TrendingUp } from 'lucide-react';

type SearchResult = ProductCardData & { highlight: { name: HighlightRange[]; tagline: HighlightRange[] } };

const termLink = 'rounded-full border border-border bg-surface px-3 py-1 text-sm hover:text-foreground';

function TermList({ terms }: { terms: string[] }) {
    return (
        <ul className="flex flex-wrap gap-2">
            {terms.map((t) => (
                <li key={t}>
                    <Link href={`/search?q=${encodeURIComponent(t)}`} className={termLink}>
                        {t}
                    </Link>
                </li>
            ))}
        </ul>
    );
}

export default function Search({
    products,
    filters,
    sort,
    degraded,
    hasSearch,
    options,
    categories,
    popular,
    recent,
    seo,
}: {
    products: Paginated<SearchResult>;
    filters: DirectoryFilters;
    sort: string;
    degraded: boolean;
    hasSearch: boolean;
    options: DirectoryOptions;
    categories: { name: string; slug: string }[];
    popular: string[];
    recent: string[];
    seo: Seo;
}) {
    const q = filters.q ?? '';

    return (
        <PublicLayout>
            <Head title={q ? `Search results for "${q}"` : 'Search'}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                <meta head-key="robots" name="robots" content="noindex, follow" />
            </Head>
            <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <h1 className="mb-6 text-3xl font-semibold tracking-tight">{q ? `Results for \u201c${q}\u201d` : 'Search'}</h1>
                <SearchBox key={q} variant="page" defaultValue={q} label="Search products" placeholder="Search products, categories, tags..." submitLabel="Search" className="mb-8 max-w-2xl" />

                {!hasSearch ? (
                    <div className="space-y-8">
                        <section aria-labelledby="popular-heading">
                            <h2 id="popular-heading" className="mb-3 flex items-center gap-2 text-lg font-semibold">
                                <TrendingUp className="h-4 w-4" aria-hidden="true" /> Popular searches
                            </h2>
                            <TermList terms={popular} />
                        </section>
                        {recent.length > 0 && (
                            <section aria-labelledby="recent-heading">
                                <div className="mb-3 flex items-center justify-between gap-4">
                                    <h2 id="recent-heading" className="flex items-center gap-2 text-lg font-semibold">
                                        <Clock className="h-4 w-4" aria-hidden="true" /> Your recent searches
                                    </h2>
                                    <Button variant="ghost" size="sm" onClick={() => router.delete('/search/recent', { preserveScroll: true })}>
                                        Clear recent searches
                                    </Button>
                                </div>
                                <TermList terms={recent} />
                            </section>
                        )}
                    </div>
                ) : (
                    <div className="grid gap-8 lg:grid-cols-[16rem_1fr]">
                        <aside aria-label="Filters">
                            <FilterSidebar
                                key={JSON.stringify([filters, sort])}
                                action="/search"
                                filters={filters}
                                sort={sort}
                                options={options}
                                categories={categories}
                                defaultSort="relevance"
                                showSearch={false}
                            />
                        </aside>
                        <section aria-label="Results">
                            <h2 id="results-heading" tabIndex={-1} className="sr-only">
                                Results
                            </h2>
                            {degraded && (
                                <p role="status" className="mb-4 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                                    Our search engine is temporarily unavailable, so these are basic name and tagline matches.
                                </p>
                            )}
                            <p className="mb-4 text-sm text-muted-foreground" aria-live="polite">
                                {products.total} {products.total === 1 ? 'product' : 'products'}
                            </p>
                            {products.data.length === 0 ? (
                                <EmptyState
                                    icon={<SearchX className="h-6 w-6" aria-hidden="true" />}
                                    title="No products found"
                                    description="Check the spelling, remove a filter, or try one of these popular searches."
                                    action={
                                        <div className="flex flex-col items-center gap-4">
                                            <TermList terms={popular} />
                                            <Button asChild variant="secondary" size="sm">
                                                <Link href="/categories">Browse categories</Link>
                                            </Button>
                                        </div>
                                    }
                                />
                            ) : (
                                <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                    {products.data.map((p) => (
                                        <li key={p.id}>
                                            <ProductCard product={p} highlight={p.highlight} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <Pagination links={products.links} className="mt-8" />
                        </section>
                    </div>
                )}
            </div>
        </PublicLayout>
    );
}
