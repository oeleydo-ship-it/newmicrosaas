import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { formatDate } from '@/lib/format';
import { Stars } from '@/Pages/Products/partials/Reviews';
import { Head, Link } from '@inertiajs/react';
import { Star } from 'lucide-react';

interface OwnerReview {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    owner_response: string | null;
    author: string;
    created_at: string | null;
    product: { name: string; slug: string };
}

interface Props {
    reviews: { data: OwnerReview[]; links: PaginationLink[]; total: number };
}

export default function Reviews({ reviews }: Props) {
    return (
        <OwnerLayout>
            <Head title="Product Reviews" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Reviews on your products</h1>

            {reviews.data.length === 0 ? (
                <EmptyState
                    icon={<Star className="h-6 w-6" aria-hidden="true" />}
                    title="No reviews yet"
                    description="Reviews left on your owned products will appear here so you can respond."
                />
            ) : (
                <ul className="space-y-3">
                    {reviews.data.map((r) => (
                        <li key={r.id} className="rounded-lg border border-border bg-surface p-4">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <Link href={`/products/${r.product.slug}#reviews`} className="font-medium hover:underline">
                                    {r.product.name}
                                </Link>
                                <Stars value={r.rating} />
                                <span className="text-xs text-muted-foreground">
                                    {r.author} · {formatDate(r.created_at)}
                                </span>
                            </div>
                            {r.title && <p className="mt-1 font-semibold">{r.title}</p>}
                            <p className="mt-1 whitespace-pre-line text-sm">{r.body}</p>
                            <div className="mt-3">
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={`/products/${r.product.slug}#reviews`}>
                                        {r.owner_response ? 'View response' : 'Respond on product page'}
                                    </Link>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <Pagination links={reviews.links} className="mt-6" />
        </OwnerLayout>
    );
}
