import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { formatDate } from '@/lib/format';
import { Stars } from '@/Pages/Products/partials/Reviews';
import { Head, Link } from '@inertiajs/react';
import { Star } from 'lucide-react';

interface Paged<T> {
    data: T[];
    links: PaginationLink[];
    total: number;
}
interface Mine {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    created_at: string | null;
    hidden: boolean;
    owner_response: string | null;
    product: { name: string; slug: string };
}
interface Received {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    created_at: string | null;
    author: string;
    responded: boolean;
    product: { name: string; slug: string };
}

export default function Reviews({ mine, received }: { mine: Paged<Mine>; received: Paged<Received> | null }) {
    return (
        <DashboardLayout>
            <Head title="Reviews" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Reviews</h1>

            <section aria-labelledby="mine" className="mb-10">
                <h2 id="mine" className="mb-3 text-lg font-semibold">
                    Written by you
                </h2>
                {mine.data.length === 0 ? (
                    <EmptyState
                        icon={<Star className="h-6 w-6" aria-hidden="true" />}
                        title="You have not reviewed anything yet"
                        description="Share your experience on a product page to help others decide."
                        action={<Button asChild><Link href="/products">Browse products</Link></Button>}
                    />
                ) : (
                    <ul className="space-y-3">
                        {mine.data.map((r) => (
                            <li key={r.id} className="rounded-lg border border-border bg-surface p-4">
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Link href={`/products/${r.product.slug}#reviews`} className="font-medium hover:underline">
                                        {r.product.name}
                                    </Link>
                                    <Stars value={r.rating} />
                                    <span className="text-xs text-muted-foreground">{formatDate(r.created_at)}</span>
                                </div>
                                {r.title && <p className="mt-1 font-semibold">{r.title}</p>}
                                {r.hidden && <p role="status" className="mt-2 rounded-md bg-muted px-3 py-2 text-sm">Hidden by our moderators: not visible to others and not counted in the rating.</p>}
                                <p className="mt-1 whitespace-pre-line text-sm">{r.body}</p>
                                {r.owner_response && (
                                    <p className="mt-2 border-l-2 border-primary bg-muted/50 px-3 py-2 text-sm">
                                        <span className="block text-xs font-semibold text-muted-foreground">Response from the owner</span>
                                        {r.owner_response}
                                    </p>
                                )}
                                {!r.hidden && (
                                    <div className="mt-3">
                                        <Button asChild size="sm" variant="secondary">
                                            <Link href={`/products/${r.product.slug}#reviews`}>Edit or delete on the product page</Link>
                                        </Button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination links={mine.links} className="mt-4" />
            </section>

            {received && (
                <section aria-labelledby="received">
                    <h2 id="received" className="mb-3 text-lg font-semibold">
                        On products you own
                    </h2>
                    {received.data.length === 0 ? (
                        <p className="rounded-md border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">No reviews on your products yet.</p>
                    ) : (
                        <ul className="space-y-3">
                            {received.data.map((r) => (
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
                                            <Link href={`/products/${r.product.slug}#reviews`}>{r.responded ? 'View your response' : 'Respond on the product page'}</Link>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination links={received.links} className="mt-4" />
                </section>
            )}
        </DashboardLayout>
    );
}
