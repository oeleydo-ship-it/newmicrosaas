import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, Link } from '@inertiajs/react';

interface PlacementRow {
    id: number;
    slot: string;
    status: string;
    amount_formatted: string;
    starts_at: string | null;
    ends_at: string | null;
    product: { name: string; slug: string } | null;
    user_email: string | null;
}

interface Props {
    placements: { data: PlacementRow[]; links: PaginationLink[]; total: number };
}

export default function Featured({ placements }: Props) {
    return (
        <AdminLayout>
            <Head title="Sponsored Placements" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Sponsored Placements</h1>

            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Product</th>
                            <th className="p-3 font-medium">Slot</th>
                            <th className="p-3 font-medium">Status</th>
                            <th className="p-3 font-medium">Amount</th>
                            <th className="p-3 font-medium">Window</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {placements.data.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="p-6 text-center text-muted-foreground">
                                    No sponsored placements yet.
                                </td>
                            </tr>
                        ) : (
                            placements.data.map((p) => (
                                <tr key={p.id}>
                                    <td className="p-3 font-medium">
                                        {p.product ? (
                                            <Link href={`/products/${p.product.slug}`} className="hover:underline">
                                                {p.product.name}
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="p-3">{p.slot}</td>
                                    <td className="p-3">
                                        <Badge variant={p.status === 'active' ? 'primary' : 'default'}>{p.status}</Badge>
                                    </td>
                                    <td className="p-3">{p.amount_formatted}</td>
                                    <td className="p-3 text-xs text-muted-foreground">
                                        {p.starts_at ? formatDate(p.starts_at) : '—'} → {p.ends_at ? formatDate(p.ends_at) : '—'}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>

            <Pagination links={placements.links} className="mt-6" />
        </AdminLayout>
    );
}
