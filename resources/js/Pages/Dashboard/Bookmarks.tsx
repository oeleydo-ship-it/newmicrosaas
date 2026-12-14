import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ProductCard, ProductCardData } from '@/Components/domain/ProductCard';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link } from '@inertiajs/react';
import { Bookmark } from 'lucide-react';

interface Props {
    products: { data: ProductCardData[]; links: PaginationLink[]; total: number };
}

/** Private to the signed-in user. Each card keeps its working bookmark toggle; reload to see the list without it. */
export default function Bookmarks({ products }: Props) {
    return (
        <DashboardLayout>
            <Head title="Bookmarks" />
            <AdminFlash />
            <div className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight">Bookmarks</h1>
                <p className="mt-1 text-sm text-muted-foreground">Only you can see this list.</p>
            </div>
            {products.data.length === 0 ? (
                <EmptyState
                    icon={<Bookmark className="h-6 w-6" aria-hidden="true" />}
                    title="No bookmarks yet"
                    description="Use the bookmark button on any product to save it here."
                    action={<Button asChild><Link href="/products">Browse products</Link></Button>}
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
            <Pagination links={products.links} className="mt-6" />
        </DashboardLayout>
    );
}
