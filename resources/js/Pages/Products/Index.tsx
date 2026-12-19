import { DirectoryFilters, DirectoryOptions } from '@/Components/domain/FilterSidebar';
import { Paginated, ProductListing, Seo } from '@/Components/domain/ProductListing';
import { ProductCardData } from '@/Components/domain/ProductCard';
import { RecentlyViewed } from '@/Components/domain/RecentlyViewed';
import { SponsoredCard, SponsoredSlot } from '@/Components/domain/SponsoredSlot';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function Index(props: {
    products: Paginated<ProductCardData>;
    filters: DirectoryFilters;
    sort: string;
    options: DirectoryOptions;
    seo: Seo;
    categories: { name: string; slug: string }[];
    sponsored?: SponsoredCard[];
}) {
    return (
        <PublicLayout>
            <Head title="Browse AI and SaaS products" />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <h1 className="mb-6 text-3xl font-semibold tracking-tight">Browse products</h1>
                <RecentlyViewed className="mb-6" />
                <SponsoredSlot items={props.sponsored} className="mb-6" />
                <ProductListing {...props} action="/products" />
            </div>
        </PublicLayout>
    );
}
