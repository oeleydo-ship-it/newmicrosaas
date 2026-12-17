import { DirectoryFilters, DirectoryOptions } from '@/Components/domain/FilterSidebar';
import { ProductCardData } from '@/Components/domain/ProductCard';
import { Paginated, ProductListing, Seo } from '@/Components/domain/ProductListing';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function Show({
    category,
    ...props
}: {
    category: { name: string; slug: string; description: string | null; icon: string | null };
    products: Paginated<ProductCardData>;
    filters: DirectoryFilters;
    sort: string;
    options: DirectoryOptions;
    seo: Seo;
}) {
    return (
        <PublicLayout>
            <Head title={`${category.name} products`} />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <h1 className="text-3xl font-semibold tracking-tight">{category.name}</h1>
                {category.description && <p className="mt-2 max-w-2xl text-muted-foreground">{category.description}</p>}
                <div className="mt-6">
                    <ProductListing {...props} action={`/categories/${category.slug}`} />
                </div>
            </div>
        </PublicLayout>
    );
}
