import { Card } from '@/Components/ui/Card';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';

interface Props {
    stats: {
        users: number;
        published_products: number;
        pending_submissions: number;
        live_launches: number;
        failed_extractions: number;
        open_review_reports: number;
        ai_cost_usd: number;
    };
}

function Tile({ label, value, href }: { label: string; value: string | number; href?: string }) {
    const body = (
        <Card className="p-4 transition-shadow hover:shadow-md">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="mt-1 text-2xl font-semibold">{value}</p>
        </Card>
    );
    return href ? <Link href={href}>{body}</Link> : body;
}

export default function Overview({ stats }: Props) {
    return (
        <AdminLayout>
            <Head title="Admin Overview" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Admin Overview</h1>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Tile label="Total users" value={stats.users} href="/admin/users" />
                <Tile label="Published products" value={stats.published_products} href="/admin/products" />
                <Tile label="Pending submissions" value={stats.pending_submissions} href="/admin/submissions" />
                <Tile label="Live launches" value={stats.live_launches} href="/admin/launches" />
                <Tile label="Failed extractions" value={stats.failed_extractions} href="/admin/extraction-jobs" />
                <Tile label="Open review reports" value={stats.open_review_reports} href="/admin/reviews" />
                <Tile label="Estimated AI cost" value={`$${stats.ai_cost_usd.toFixed(4)}`} href="/admin/analytics" />
                <Tile label="Queue dashboard" value="Horizon" href="/horizon" />
            </div>
        </AdminLayout>
    );
}
