import { CategoryCard, CategoryCardData } from '@/Components/domain/CategoryCard';
import { EmptyState } from '@/Components/ui/EmptyState';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';
import { Folder } from 'lucide-react';

export default function Index({ categories, seo }: { categories: CategoryCardData[]; seo: { canonical: string } }) {
    return (
        <PublicLayout>
            <Head title="AI &amp; SaaS Software Categories">
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
            </Head>
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <h1 className="mb-6 text-3xl font-semibold tracking-tight">Categories</h1>
                {categories.length === 0 ? (
                    <EmptyState icon={<Folder className="h-6 w-6" aria-hidden="true" />} title="No categories yet" description="Categories will appear here soon." />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {categories.map((c) => (
                            <li key={c.id}>
                                <CategoryCard category={c} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </PublicLayout>
    );
}
