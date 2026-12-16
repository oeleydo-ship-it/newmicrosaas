import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router } from '@inertiajs/react';

interface LaunchRow {
    id: number;
    slug: string;
    status: string;
    tagline: string;
    launch_date: string;
    votes_count: number;
    product: { name: string; slug: string } | null;
}

export default function Launches({ launches }: { launches: { data: LaunchRow[]; links: PaginationLink[]; total: number } }) {
    return (
        <AdminLayout>
            <Head title="Launch Moderation" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Launches</h1>
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Product</th>
                            <th className="p-3 font-medium">Date</th>
                            <th className="p-3 font-medium">Status</th>
                            <th className="p-3 font-medium">Votes</th>
                            <th className="p-3 font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {launches.data.map((l) => (
                            <tr key={l.id}>
                                <td className="p-3 font-medium">{l.product?.name ?? l.slug}</td>
                                <td className="p-3">{l.launch_date}</td>
                                <td className="p-3">
                                    <Badge variant={l.status === 'live' ? 'primary' : 'default'}>{l.status}</Badge>
                                </td>
                                <td className="p-3">{l.votes_count}</td>
                                <td className="p-3">
                                    {l.status === 'pending_approval' && (
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() => router.post(`/admin/launches/${l.id}/approve`, {}, { preserveScroll: true })}
                                            >
                                                Approve
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => router.post(`/admin/launches/${l.id}/reject`, {}, { preserveScroll: true })}
                                            >
                                                Reject
                                            </Button>
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
            <Pagination links={launches.links} className="mt-6" />
        </AdminLayout>
    );
}
