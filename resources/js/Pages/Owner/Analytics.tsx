import { Card } from '@/Components/ui/Card';
import { NativeSelect } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, router } from '@inertiajs/react';

interface DailyRow {
    date: string;
    views: number;
    unique_visitors: number;
    outbound_clicks: number;
}

interface Props {
    products: { id: number; name: string; slug: string }[];
    selected_slug: string | null;
    totals: { views: number; unique_visitors: number; outbound_clicks: number };
    daily: DailyRow[];
}

export default function Analytics({ products, selected_slug, totals, daily }: Props) {
    return (
        <OwnerLayout>
            <Head title="Product Analytics" />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Analytics (Last 30 days)</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Aggregated daily metrics. No personal visitor data is stored.
                    </p>
                </div>
                {products.length > 0 && (
                    <NativeSelect
                        aria-label="Filter by product"
                        value={selected_slug ?? ''}
                        onChange={(e) => {
                            const slug = e.target.value;
                            router.get('/owner/analytics', slug ? { product: slug } : {});
                        }}
                    >
                        <option value="">All owned products</option>
                        {products.map((p) => (
                            <option key={p.id} value={p.slug}>
                                {p.name}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">Page views</p>
                    <p className="mt-1 text-2xl font-semibold">{totals.views}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">Unique visitors</p>
                    <p className="mt-1 text-2xl font-semibold">{totals.unique_visitors}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">Outbound clicks</p>
                    <p className="mt-1 text-2xl font-semibold">{totals.outbound_clicks}</p>
                </Card>
            </div>

            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Date (UTC)</th>
                            <th className="p-3 font-medium">Views</th>
                            <th className="p-3 font-medium">Unique visitors</th>
                            <th className="p-3 font-medium">Outbound clicks</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {daily.length === 0 ? (
                            <tr>
                                <td colSpan={4} className="p-6 text-center text-muted-foreground">
                                    No aggregated analytics yet for this period.
                                </td>
                            </tr>
                        ) : (
                            daily.map((row) => (
                                <tr key={row.date}>
                                    <td className="p-3 font-medium">{row.date}</td>
                                    <td className="p-3">{row.views}</td>
                                    <td className="p-3">{row.unique_visitors}</td>
                                    <td className="p-3">{row.outbound_clicks}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>
        </OwnerLayout>
    );
}
