import { DirectoryFilters, DirectoryOptions, FilterSidebar } from '@/Components/domain/FilterSidebar';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import { Head } from '@inertiajs/react';
import { SearchX } from 'lucide-react';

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
    return (
        <>
            <Head>
                <link rel="canonical" href={seo.canonical} />
                {seo.noindex && <meta name="robots" content="noindex,follow" />}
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
                            {products.data.map((p) => (
                                <li key={p.id}>
                                    <ProductCard product={p} />
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination links={products.links} className="mt-8" />
                </section>
            </div>
        </>
    );
}
