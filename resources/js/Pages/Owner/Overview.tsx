import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link } from '@inertiajs/react';
import { BarChart3, ExternalLink, Eye, Package, Star, Users } from 'lucide-react';
import { ReactNode } from 'react';

interface Props {
    stats: {
        products: number;
        views_30d: number;
        unique_visitors_30d: number;
        clicks_30d: number;
        reviews: number;
        pending_edits: number;
    };
}

function Metric({ icon, label, value }: { icon: ReactNode; label: string; value: number }) {
    return (
        <Card className="flex items-center gap-3 p-4">
            <span className="flex h-10 w-10 items-center justify-center rounded-md bg-primary-soft text-primary" aria-hidden="true">
                {icon}
            </span>
            <span>
                <span className="block text-2xl font-semibold leading-none">{value}</span>
                <span className="text-sm text-muted-foreground">{label}</span>
            </span>
        </Card>
    );
}

export default function Overview({ stats }: Props) {
    return (
        <OwnerLayout>
            <Head title="Owner Overview" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Owner Overview</h1>
                <div className="flex gap-2">
                    <Button asChild variant="secondary">
                        <Link href="/owner/products">Edit products</Link>
                    </Button>
                    <Button asChild>
                        <Link href="/owner/launches/create">Schedule launch</Link>
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Metric icon={<Package className="h-5 w-5" />} label="Owned products" value={stats.products} />
                <Metric icon={<Eye className="h-5 w-5" />} label="Views (30d)" value={stats.views_30d} />
                <Metric icon={<Users className="h-5 w-5" />} label="Unique visitors (30d)" value={stats.unique_visitors_30d} />
                <Metric icon={<ExternalLink className="h-5 w-5" />} label="Outbound clicks (30d)" value={stats.clicks_30d} />
                <Metric icon={<Star className="h-5 w-5" />} label="Reviews received" value={stats.reviews} />
                <Metric icon={<BarChart3 className="h-5 w-5" />} label="Pending edit requests" value={stats.pending_edits} />
            </div>
        </OwnerLayout>
    );
}
