import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, router } from '@inertiajs/react';

interface ReviewRow {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    hidden: boolean;
    hidden_reason: string | null;
    open_reports: number;
    author: string;
    product: { name: string; slug: string } | null;
    created_at: string | null;
}

export default function Reviews({ reviews }: { reviews: { data: ReviewRow[]; links: PaginationLink[]; total: number } }) {
    return (
        <AdminLayout>
            <Head title="Review Moderation" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Review Moderation</h1>
            <div className="space-y-3">
                {reviews.data.map((r) => (
                    <Card key={r.id} className="p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                <span className="font-semibold">{r.product?.name ?? 'Product'}</span>
                                <Badge variant="default">{r.rating} ★</Badge>
                                {r.open_reports > 0 && <Badge variant="primary">{r.open_reports} open reports</Badge>}
                                {r.hidden && <Badge variant="default">Hidden</Badge>}
                                <span className="text-xs text-muted-foreground">
                                    by {r.author} · {formatDate(r.created_at)}
                                </span>
                            </div>
                            <div className="flex gap-2">
                                {r.hidden ? (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => router.post(`/admin/reviews/${r.id}/unhide`, {}, { preserveScroll: true })}
                                    >
                                        Unhide
                                    </Button>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        onClick={() =>
                                            router.post(
                                                `/admin/reviews/${r.id}/hide`,
                                                { reason: 'Moderated by staff' },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Hide
                                    </Button>
                                )}
                            </div>
                        </div>
                        {r.title && <p className="mt-2 font-medium">{r.title}</p>}
                        <p className="mt-1 whitespace-pre-line text-sm text-muted-foreground">{r.body}</p>
                    </Card>
                ))}
            </div>
            <Pagination links={reviews.links} className="mt-6" />
        </AdminLayout>
    );
}
