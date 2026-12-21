import { BlogHeader, BlogStatus, money, useLiveReload } from '@/Components/blog/BlogAdmin';
import { Run as RunData, stageLabels } from '@/Components/blog/RunTable';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDateTime } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    run: RunData;
    logs: { id: number; level: string; event: string; message: string; at: string }[];
    calls: { id: number; operation: string; model: string; status: string; input_tokens: number; output_tokens: number; cost: number | null }[];
}

export default function Run({ run, logs, calls }: Props) {
    const live = run.status === 'queued' || run.status === 'running';
    useLiveReload(live, ['run', 'logs', 'calls'], 5000);

    return (
        <AdminLayout>
            <Head title={`Run ${run.id}`} />
            <BlogHeader
                title={run.title}
                description={`Run ${run.id}, attempt ${run.attempt}${run.model ? `, ${run.model}` : ''}`}
                actions={
                    <>
                        {run.can_retry && <Button onClick={() => router.post(`/admin/blog/schedules/${run.schedule_id}/start`)}>Retry</Button>}
                        {live && run.schedule_id && (
                            <Button variant="secondary" onClick={() => router.delete(`/admin/blog/schedules/${run.schedule_id}`)}>
                                Cancel
                            </Button>
                        )}
                        {run.post_id && (
                            <Button asChild variant="secondary">
                                <Link href={`/admin/blog/${run.post_id}/edit`}>Open article</Link>
                            </Button>
                        )}
                    </>
                }
            />
            <Card className="mb-6 p-5">
                <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    <BlogStatus status={run.status} />
                    <span>{stageLabels[run.stage] ?? run.stage}</span>
                    <span className="text-muted-foreground">Started {formatDateTime(run.started_at) || 'not yet'}</span>
                    {run.finished_at && <span className="text-muted-foreground">Ended {formatDateTime(run.finished_at)}</span>}
                    <span>{money(run.cost)}</span>
                    {run.recoveries > 0 && <span className="text-muted-foreground">Continued {run.recoveries} times after an interruption</span>}
                </div>
                {run.error_message && <p className={`mt-3 text-sm ${run.status === 'failed' ? 'text-destructive' : 'text-warning'}`}>{run.error_message}</p>}
            </Card>
            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="h-fit p-5">
                    <h2 className="font-semibold">What happened</h2>
                    <ol className="mt-3 space-y-3 text-sm">
                        {logs.map((l) => (
                            <li key={l.id}>
                                <p className={l.level === 'error' ? 'text-destructive' : l.level === 'warning' ? 'text-warning' : ''}>{l.message}</p>
                                <p className="text-xs text-muted-foreground">{formatDateTime(l.at)}</p>
                            </li>
                        ))}
                        {logs.length === 0 && <li className="text-muted-foreground">Nothing recorded. Details are deleted after some time.</li>}
                    </ol>
                </Card>
                <Card className="h-fit overflow-x-auto">
                    <h2 className="px-5 pt-5 font-semibold">AI calls</h2>
                    <table className="mt-3 w-full text-left text-sm">
                        <thead className="border-b border-border text-xs text-muted-foreground">
                            <tr>
                                <th className="px-5 py-2 font-medium">Step</th>
                                <th className="px-3 py-2 text-right font-medium">In</th>
                                <th className="px-3 py-2 text-right font-medium">Out</th>
                                <th className="px-5 py-2 text-right font-medium">Cost</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {calls.map((c) => (
                                <tr key={c.id}>
                                    <td className="px-5 py-2">
                                        {c.operation}
                                        {c.status !== 'settled' && <span className="ml-2 text-xs text-muted-foreground">{c.status === 'released' ? 'not billed' : c.status}</span>}
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">{c.input_tokens.toLocaleString('en-US')}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{c.output_tokens.toLocaleString('en-US')}</td>
                                    <td className="px-5 py-2 text-right tabular-nums">{c.cost === null ? 'Unknown price' : money(c.cost)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            </div>
        </AdminLayout>
    );
}
