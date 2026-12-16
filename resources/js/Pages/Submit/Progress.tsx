import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { SubmissionStatusBadge } from '@/Components/domain/SubmissionStatusBadge';
import { Button } from '@/Components/ui/Button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/Card';
import { StageState, SubmissionStatusPayload, useSubmissionStatus } from '@/Hooks/useSubmissionStatus';
import PublicLayout from '@/Layouts/PublicLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Circle, Loader2, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Props {
    submission: { id: number; submitted_url: string; domain: string; created_at: string | null };
    initial: SubmissionStatusPayload;
    statusUrl: string;
    product: { name: string; url: string } | null;
    rejection_reason: string | null;
}

const stateText: Record<StageState, string> = { done: 'Done', current: 'In progress', pending: 'Waiting', failed: 'Failed' };

function StageIcon({ state }: { state: StageState }) {
    const c = 'h-5 w-5 shrink-0';
    if (state === 'done') return <CheckCircle2 className={cn(c, 'text-success')} aria-hidden="true" />;
    if (state === 'current') return <Loader2 className={cn(c, 'text-primary motion-safe:animate-spin')} aria-hidden="true" />;
    if (state === 'failed') return <XCircle className={cn(c, 'text-destructive')} aria-hidden="true" />;
    return <Circle className={cn(c, 'text-muted-foreground')} aria-hidden="true" />;
}

export default function Progress({ submission, initial, statusUrl, product, rejection_reason }: Props) {
    const { status: s, trouble } = useSubmissionStatus(statusUrl, initial);
    const [confirmCancel, setConfirmCancel] = useState(false);
    const [busy, setBusy] = useState(false);
    const post = (path: string, onDone?: () => void) =>
        router.post(`/submissions/${submission.id}/${path}`, {}, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                onDone?.();
            },
        });

    const working = s.status === 'queued' || s.status === 'processing';

    return (
        <PublicLayout>
            <Head title="Your submission" />
            <AdminFlash />
            <div className="mx-auto max-w-2xl px-4 py-12">
                <h1 className="text-2xl font-semibold tracking-tight">Your submission</h1>
                <Card className="mt-6">
                    <CardHeader>
                        <div className="flex flex-wrap items-center gap-2">
                            <CardTitle>{submission.domain}</CardTitle>
                            <SubmissionStatusBadge status={s.status} />
                        </div>
                        {/* Plain text only: never rendered as HTML. */}
                        <CardDescription className="break-all">{submission.submitted_url}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {/* Announces each change of what the server reports, and nothing else. */}
                        <p role="status" aria-live="polite" className="text-sm font-medium">
                            {s.stage_label}
                        </p>

                        <ol className="mt-4 space-y-3" aria-label="Analysis steps">
                            {s.stages.map((st) => (
                                <li key={st.key} className="flex items-center gap-3" aria-current={st.state === 'current' ? 'step' : undefined}>
                                    <StageIcon state={st.state} />
                                    <span className={cn('text-sm', st.state === 'pending' ? 'text-muted-foreground' : 'text-foreground', st.state === 'current' && 'font-medium')}>{st.label}</span>
                                    <span className="sr-only">{stateText[st.state]}</span>
                                </li>
                            ))}
                        </ol>

                        {trouble && (
                            <p role="status" className="mt-4 flex items-center gap-2 rounded-md bg-warning/10 px-3 py-2 text-sm text-warning">
                                <AlertCircle className="h-4 w-4 shrink-0" aria-hidden="true" />
                                We are having trouble checking progress. Trying again shortly. You can also reload the page.
                            </p>
                        )}

                        {s.status === 'failed' && s.failure && (
                            <div role="alert" className="mt-4 rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm">
                                <p className="font-medium text-destructive">We couldn&apos;t finish the analysis.</p>
                                <p className="mt-1">{s.failure.message}</p>
                                {!s.can_retry && <p className="mt-1 text-muted-foreground">Trying again would give the same result. Check the address and start a new submission.</p>}
                            </div>
                        )}

                        {s.status === 'submitted' && (
                            <p className="mt-4 text-sm">Your listing is waiting for a moderator. We will email you once it has been reviewed.</p>
                        )}
                        {s.status === 'approved' && (
                            <p className="mt-4 text-sm">
                                Approved and live.{' '}
                                {product && (
                                    <Link href={product.url} className="font-medium text-primary underline">
                                        View {product.name}
                                    </Link>
                                )}
                            </p>
                        )}
                        {s.status === 'rejected' && (
                            <div className="mt-4 rounded-md border border-border p-3 text-sm">
                                <p className="font-medium">This submission was not accepted.</p>
                                {rejection_reason && <p className="mt-1 whitespace-pre-line">{rejection_reason}</p>}
                            </div>
                        )}
                        {s.status === 'cancelled' && <p className="mt-4 text-sm">This submission was cancelled.</p>}
                    </CardContent>
                </Card>

                <div className="mt-4 flex flex-wrap gap-2">
                    {s.can_edit && s.preview_url && (
                        <Button asChild>
                            <Link href={s.preview_url}>Review and edit your listing</Link>
                        </Button>
                    )}
                    {s.status === 'failed' && (
                        <Button onClick={() => post('manual')} disabled={busy}>
                            {busy ? 'Opening...' : 'Enter details manually'}
                        </Button>
                    )}
                    {s.can_retry && (
                        <Button variant={s.status === 'failed' ? 'secondary' : 'primary'} onClick={() => post('retry')} disabled={busy}>
                            {busy ? 'Working...' : 'Try again'}
                        </Button>
                    )}
                    {s.can_cancel && (
                        <Button variant="secondary" onClick={() => setConfirmCancel(true)} disabled={busy}>
                            Cancel submission
                        </Button>
                    )}
                    {!working && (
                        <Button asChild variant="ghost">
                            <Link href="/submit">Submit another</Link>
                        </Button>
                    )}
                    <Button asChild variant="ghost">
                        <Link href="/dashboard/submissions">All my submissions</Link>
                    </Button>
                </div>
            </div>

            <ConfirmDialog
                open={confirmCancel}
                onOpenChange={setConfirmCancel}
                title="Cancel this submission?"
                description="Analysis stops and the draft is discarded. You can submit the website again later."
                confirmLabel="Cancel submission"
                destructive
                processing={busy}
                onConfirm={() => post('cancel', () => setConfirmCancel(false))}
            />
        </PublicLayout>
    );
}
