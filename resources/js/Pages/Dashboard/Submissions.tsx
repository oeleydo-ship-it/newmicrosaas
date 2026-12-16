import { SubmissionStatusBadge } from '@/Components/domain/SubmissionStatusBadge';
import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { useState } from 'react';

interface Row {
    id: number;
    domain: string;
    status: string;
    stage_label: string;
    created_at: string | null;
    can_retry: boolean;
    can_cancel: boolean;
    preview_url: string | null;
    progress_url: string;
    failure: string | null;
    rejection_reason: string | null;
    product: { name: string; url: string } | null;
}

interface Props {
    submissions: { data: Row[]; links: PaginationLink[]; total: number };
}

export default function Submissions({ submissions }: Props) {
    const [cancelling, setCancelling] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const run = (row: Row, verb: 'retry' | 'cancel', done?: () => void) =>
        router.post(`/submissions/${row.id}/${verb}`, {}, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                done?.();
            },
        });

    return (
        <DashboardLayout>
            <Head title="My submissions" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">My submissions</h1>
                <Button asChild>
                    <Link href="/submit">Submit a product</Link>
                </Button>
            </div>

            {submissions.data.length === 0 ? (
                <EmptyState
                    icon={<Inbox className="h-6 w-6" aria-hidden="true" />}
                    title="No submissions yet"
                    description="Submit your website and we will draft a listing for you to review."
                    action={<Button asChild><Link href="/submit">Submit a product</Link></Button>}
                />
            ) : (
                <ul className="space-y-3">
                    {submissions.data.map((r) => (
                        <li key={r.id} className="rounded-lg border border-border bg-surface p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="font-medium">{r.domain}</h2>
                                <SubmissionStatusBadge status={r.status} />
                                {r.created_at && <span className="text-xs text-muted-foreground">{new Date(r.created_at).toLocaleDateString()}</span>}
                            </div>
                            {r.failure && <p className="mt-1 text-sm text-destructive">{r.failure}</p>}
                            {r.rejection_reason && <p className="mt-1 whitespace-pre-line text-sm text-muted-foreground">Reason: {r.rejection_reason}</p>}
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={r.progress_url}>View progress</Link>
                                </Button>
                                {r.preview_url && (
                                    <Button asChild size="sm">
                                        <Link href={r.preview_url}>
                                            {r.status === 'ready' ? 'Review and edit' : 'Edit & resubmit'}
                                        </Link>
                                    </Button>
                                )}
                                {r.product && (
                                    <Button asChild size="sm" variant="secondary">
                                        <Link href={r.product.url}>View listing</Link>
                                    </Button>
                                )}
                                {r.can_retry && (
                                    <Button size="sm" disabled={busy} onClick={() => run(r, 'retry')}>
                                        Try again
                                    </Button>
                                )}
                                {r.can_cancel && (
                                    <Button size="sm" variant="ghost" disabled={busy} onClick={() => setCancelling(r)}>
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pagination links={submissions.links} className="mt-6" />

            <ConfirmDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title={`Cancel ${cancelling?.domain ?? 'this submission'}?`}
                description="Analysis stops and the draft is discarded. You can submit the website again later."
                confirmLabel="Cancel submission"
                destructive
                processing={busy}
                onConfirm={() => cancelling && run(cancelling, 'cancel', () => setCancelling(null))}
            />
        </DashboardLayout>
    );
}
