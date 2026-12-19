import { Crumb } from '@/Components/seo/Breadcrumbs';
import { DirectoryFilters, DirectoryOptions, FilterSidebar } from '@/Components/domain/FilterSidebar';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, SearchX } from 'lucide-react';
import { useState } from 'react';

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    total: number;
    current_page: number;
    last_page: number;
}

export interface Seo {
    canonical: string;
    noindex: boolean;
    title?: string;
    breadcrumbs?: Crumb[];
}

/** Shared listing body for /products and /categories/{slug}. */
export function ProductListing({
    products,
    filters,
    sort,
    options,
    seo,
    action,
    categories,
}: {
    products: Paginated<ProductCardData>;
    filters: DirectoryFilters;
    sort: string;
    options: DirectoryOptions;
    seo: Seo;
    action: string;
    categories?: { name: string; slug: string }[];
}) {
    const [compareIds, setCompareIds] = useState<number[]>([]);

    const toggleCompare = (id: number) => {
        setCompareIds((prev) => {
            if (prev.includes(id)) return prev.filter((x) => x !== id);
            if (prev.length >= 3) return prev;
            return [...prev, id];
        });
    };

    return (
        <>
            <Head>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                {seo.noindex && <meta head-key="robots" name="robots" content="noindex, follow" />}
            </Head>
            <div className="grid gap-8 lg:grid-cols-[16rem_1fr]">
                <aside aria-label="Filters">
                    <FilterSidebar key={JSON.stringify([filters, sort])} action={action} filters={filters} sort={sort} options={options} categories={categories} />
                </aside>
                <section aria-label="Results">
                    <h2 id="results-heading" tabIndex={-1} className="sr-only">
                        Results
                    </h2>
                    <p className="mb-4 text-sm text-muted-foreground" aria-live="polite">
                        {products.total} {products.total === 1 ? 'product' : 'products'}
                    </p>
                    {products.data.length === 0 ? (
                        <EmptyState
                            icon={<SearchX className="h-6 w-6" aria-hidden="true" />}
                            title={sort === 'rated' ? 'No top-rated products yet' : 'No products found'}
                            description={
                                sort === 'rated'
                                    ? 'Products appear here once they have enough reviews to be ranked fairly.'
                                    : 'Try removing a filter or searching for something else.'
                            }
                        />
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {products.data.map((p) => {
                                const checked = compareIds.includes(p.id);
                                return (
                                    <li key={p.id} className="relative">
                                        <ProductCard product={p} />
                                        <label className="absolute right-3 top-3 z-20 inline-flex cursor-pointer items-center gap-1 rounded-md border border-border bg-surface/95 px-2 py-0.5 text-[11px] font-medium text-muted-foreground shadow-sm hover:text-foreground">
                                            <input
                                                type="checkbox"
                                                checked={checked}
                                                disabled={!checked && compareIds.length >= 3}
                                                onChange={() => toggleCompare(p.id)}
                                                className="h-3.5 w-3.5 rounded border-border"
                                            />
                                            Compare
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <Pagination links={products.links} className="mt-8" />
                </section>
            </div>

            {compareIds.length > 0 && (
                <div className="fixed bottom-4 left-1/2 z-50 flex -translate-x-1/2 items-center gap-3 rounded-full border border-border bg-surface px-4 py-2.5 shadow-lg">
                    <span className="text-xs font-semibold text-foreground">
                        Compare ({compareIds.length}/3)
                    </span>
                    {compareIds.length >= 2 ? (
                        <Button asChild size="sm">
                            <Link href={`/compare?ids=${compareIds.join(',')}`}>
                                <ArrowLeftRight className="mr-1.5 h-3.5 w-3.5" />
                                Compare now
                            </Link>
                        </Button>
                    ) : (
                        <span className="text-xs text-muted-foreground">Select 1 more product</span>
                    )}
                    <button
                        type="button"
                        onClick={() => setCompareIds([])}
                        className="text-xs text-muted-foreground hover:text-foreground"
                    >
                        Clear
                    </button>
                </div>
            )}
        </>
    );
}
