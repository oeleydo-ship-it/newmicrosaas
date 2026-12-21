import { BlogStatus, inZone, money } from '@/Components/blog/BlogAdmin';
import { Button } from '@/Components/ui/Button';
import { Link, router } from '@inertiajs/react';

export interface Run {
    id: number;
    kind: string;
    status: string;
    stage: string;
    attempt: number;
    provider: string | null;
    model: string | null;
    title: string;
    post_id: number | null;
    schedule_id: number | null;
    can_retry: boolean;
    input_tokens: number;
    output_tokens: number;
    cost: number;
    error_code: string | null;
    error_message: string | null;
    recoveries: number;
    next_attempt_at: string | null;
    created_at: string | null;
    started_at: string | null;
    finished_at: string | null;
}

export const stageLabels: Record<string, string> = {
    discover: 'Finding topics',
    generate: 'Writing',
    seo: 'Metadata and links',
    image: 'Featured image',
    validate: 'Quality checks',
    schedule: 'Scheduling',
    section: 'Rewriting a section',
};

export function RunTable({ runs, timezone = 'UTC', empty }: { runs: Run[]; timezone?: string; empty: string }) {
    if (runs.length === 0) return <p className="p-6 text-center text-sm text-muted-foreground">{empty}</p>;

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                    <tr>
                        <th className="px-4 py-2.5 font-medium">Article</th>
                        <th className="px-4 py-2.5 font-medium">Status</th>
                        <th className="hidden px-4 py-2.5 font-medium md:table-cell">Started</th>
                        <th className="hidden px-4 py-2.5 text-right font-medium md:table-cell">Tokens</th>
                        <th className="px-4 py-2.5 text-right font-medium">Cost</th>
                        <th className="px-4 py-2.5" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-border">
                    {runs.map((r) => (
                        <tr key={r.id} className="align-top">
                            <td className="max-w-md px-4 py-3">
                                <Link href={`/admin/blog/runs/${r.id}`} className="font-medium hover:text-primary">
                                    {r.title}
                                </Link>
                                {r.error_message && (
                                    <p className={`mt-0.5 text-xs ${r.status === 'failed' ? 'text-destructive' : 'text-muted-foreground'}`}>
                                        {r.error_message}
                                        {r.status === 'running' && r.next_attempt_at && ` Next try: ${inZone(r.next_attempt_at, timezone)}.`}
                                    </p>
                                )}
                            </td>
                            <td className="px-4 py-3">
                                <BlogStatus status={r.status} />
                                {r.status === 'running' && <p className="mt-1 text-xs text-muted-foreground">{stageLabels[r.stage] ?? r.stage}</p>}
                            </td>
                            <td className="hidden whitespace-nowrap px-4 py-3 text-muted-foreground md:table-cell">{inZone(r.started_at ?? r.created_at, timezone)}</td>
                            <td className="hidden px-4 py-3 text-right tabular-nums text-muted-foreground md:table-cell">
                                {(r.input_tokens + r.output_tokens).toLocaleString('en-US')}
                            </td>
                            <td className="px-4 py-3 text-right tabular-nums">{money(r.cost)}</td>
                            <td className="px-4 py-3 text-right">
                                {r.can_retry && (
                                    <Button size="sm" variant="secondary" onClick={() => router.post(`/admin/blog/schedules/${r.schedule_id}/start`, {}, { preserveScroll: true })}>
                                        Retry
                                    </Button>
                                )}
                                {r.status !== 'failed' && r.post_id && (
                                    <Button asChild size="sm" variant="ghost">
                                        <Link href={`/admin/blog/${r.post_id}/edit`}>Open</Link>
                                    </Button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
