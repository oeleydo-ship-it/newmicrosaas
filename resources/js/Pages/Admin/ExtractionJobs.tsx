import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, router } from '@inertiajs/react';

interface JobRow {
    id: number;
    submission_id: number;
    url: string | null;
    status: string;
    stage: string | null;
    failed_stage: string | null;
    attempts: number;
    error_code: string | null;
    error_message: string | null;
    ai_tokens_in: number;
    ai_tokens_out: number;
    ai_cost_micros: number;
    created_at: string | null;
}

export default function ExtractionJobs({ jobs }: { jobs: { data: JobRow[]; links: PaginationLink[]; total: number } }) {
    return (
        <AdminLayout>
            <Head title="Extraction Jobs" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Extraction Jobs</h1>
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">ID</th>
                            <th className="p-3 font-medium">URL</th>
                            <th className="p-3 font-medium">Status</th>
                            <th className="p-3 font-medium">Tokens (in/out)</th>
                            <th className="p-3 font-medium">Created</th>
                            <th className="p-3 font-medium">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {jobs.data.map((j) => (
                            <tr key={j.id}>
                                <td className="p-3 font-medium">#{j.id}</td>
                                <td className="max-w-xs truncate p-3 text-xs text-muted-foreground">{j.url ?? '—'}</td>
                                <td className="p-3">
                                    <Badge variant={j.status === 'failed' ? 'primary' : 'default'}>{j.status}</Badge>
                                    {j.error_code && <p className="mt-1 text-xs text-destructive">{j.error_code}</p>}
                                </td>
                                <td className="p-3 text-xs">
                                    {j.ai_tokens_in} / {j.ai_tokens_out}
                                </td>
                                <td className="p-3 text-xs text-muted-foreground">{formatDate(j.created_at)}</td>
                                <td className="p-3">
                                    {j.status === 'failed' && (
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/admin/extraction-jobs/${j.id}/retry`, {}, { preserveScroll: true })}
                                        >
                                            Safe retry
                                        </Button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
            <Pagination links={jobs.links} className="mt-6" />
        </AdminLayout>
    );
}
