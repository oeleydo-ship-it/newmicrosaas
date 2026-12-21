import { BlogHeader } from '@/Components/blog/BlogAdmin';
import { Run, RunTable } from '@/Components/blog/RunTable';
import { Card } from '@/Components/ui/Card';
import { Label, NativeSelect } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router } from '@inertiajs/react';

export default function Runs({ runs, filters }: { runs: { data: Run[]; links: PaginationLink[] }; filters: { status: string } }) {
    return (
        <AdminLayout>
            <Head title="Generation history" />
            <BlogHeader title="Generation history" description="Every attempt, with its cost and the reason if it failed. Times are UTC." />
            <div className="mb-4 w-48">
                <Label htmlFor="run-status">Status</Label>
                <NativeSelect id="run-status" value={filters.status} onChange={(e) => router.get('/admin/blog/runs', e.target.value ? { status: e.target.value } : {}, { preserveState: true })}>
                    <option value="">All</option>
                    <option value="queued">Queued</option>
                    <option value="running">Running</option>
                    <option value="succeeded">Succeeded</option>
                    <option value="failed">Failed</option>
                    <option value="cancelled">Cancelled</option>
                </NativeSelect>
            </div>
            <Card className="overflow-hidden">
                <RunTable runs={runs.data} empty="No runs to show." />
            </Card>
            <Pagination links={runs.links} className="mt-4" />
        </AdminLayout>
    );
}
