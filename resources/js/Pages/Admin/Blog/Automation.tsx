import { BlogHeader, BlogStatus, Mode, Stat, duration, inZone, modeLabels, money, useLiveReload } from '@/Components/blog/BlogAdmin';
import { GenerateDialog } from '@/Components/blog/GenerateDialog';
import { Run, RunTable } from '@/Components/blog/RunTable';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Pause, Play } from 'lucide-react';
import { useState } from 'react';

interface Props {
    automation: { enabled: boolean; mode: Mode; timezone: string; can_manage: boolean; last_success_at: string | null };
    counts: Record<'published' | 'scheduled' | 'ai_drafts' | 'review' | 'average_seo' | 'generating' | 'planned' | 'failed' | 'topics', number>;
    usage: {
        month: string;
        input_tokens: number;
        output_tokens: number;
        calls: number;
        cost: number;
        uncertain: number;
        unpriced_calls: number;
        budget: number | null;
        per_article: number | null;
        per_article_basis: 'measured' | 'estimated' | 'unknown';
        expected_rest: number | null;
        planned_rest: number;
    };
    traffic: { days: { date: string; views: number }[]; total: number; top: { id: number; title: string; slug: string; seo_score: number; views: number }[] };
    upcoming: { key: string; title: string | null; at: string; status: string; post_id: number | null }[];
    active: Run[];
    recent: Run[];
    average_seconds: number | null;
    health: { ok: boolean; scheduler: string; last_tick_at: string | null; workers: string; missing_queues: string[]; queue_sizes: Record<string, number>; problems: string[] };
    horizon_url: string | null;
}

export default function Automation({ automation, counts, usage, traffic, upcoming, active, recent, average_seconds, health, horizon_url }: Props) {
    const [busy, setBusy] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const tz = automation.timezone;
    useLiveReload(true, ['active', 'recent', 'counts', 'upcoming', 'usage', 'health', 'automation'], active.length > 0 ? 8000 : 30000);

    const toggle = () =>
        router.put('/admin/blog/automation/toggle', { enabled: !automation.enabled }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const waiting = Object.values(health.queue_sizes ?? {}).reduce((a, b) => a + b, 0);
    const used = usage.budget ? Math.min(100, ((usage.cost + usage.uncertain) / usage.budget) * 100) : 0;
    const peak = Math.max(1, ...traffic.days.map((d) => d.views));

    return (
        <AdminLayout>
            <Head title="Blog automation" />
            <BlogHeader title="Blog automation" description="Articles are written and published on the server, day and night. This page only shows what is happening." actions={<GenerateDialog />} />

            <Card className="mb-6 flex flex-wrap items-center justify-between gap-4 p-5">
                <div>
                    <p className="text-lg font-semibold">{automation.enabled ? 'Automation is on' : 'Automation is off'}</p>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {modeLabels[automation.mode]} · {tz}
                        {automation.last_success_at && ` · Last finished article: ${inZone(automation.last_success_at, tz)}`}
                    </p>
                    <FieldError message={errors.enabled ?? errors.custom_input_price} />
                </div>
                {automation.can_manage && (
                    <div className="flex gap-2">
                        <Button asChild variant="secondary">
                            <Link href="/admin/blog/settings">Settings</Link>
                        </Button>
                        <Button onClick={toggle} disabled={busy} variant={automation.enabled ? 'secondary' : 'primary'}>
                            {automation.enabled ? <Pause className="h-4 w-4" aria-hidden="true" /> : <Play className="h-4 w-4" aria-hidden="true" />}
                            {automation.enabled ? 'Pause' : 'Turn on'}
                        </Button>
                    </div>
                )}
            </Card>

            <div className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Published" value={counts.published} href="/admin/blog?status=published" />
                <Stat label="Scheduled" value={counts.scheduled} hint={`${counts.planned} more planned`} href="/admin/blog/calendar" />
                <Stat label="AI drafts" value={counts.ai_drafts} hint={`${counts.review} awaiting approval`} href="/admin/blog?status=review" />
                <Stat label="Generating now" value={counts.generating} hint={average_seconds === null ? 'No average time yet' : `${duration(average_seconds)} on average`} />
                <Stat label="Failed" value={counts.failed} href="/admin/blog/runs?status=failed" />
                <Stat label="Topics in backlog" value={counts.topics} href="/admin/blog/topics" />
                <Stat label="Average SEO score" value={counts.published ? `${counts.average_seo}/100` : '–'} hint="Published articles" />
                <Stat label="Views, last 30 days" value={traffic.total.toLocaleString('en-US')} />
            </div>

            <div className="mb-6 grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="font-semibold">AI usage in {usage.month}</h2>
                    <p className="mt-3 text-2xl font-semibold tabular-nums">
                        {money(usage.cost)}
                        {usage.budget !== null && <span className="text-base font-normal text-muted-foreground"> of {money(usage.budget)}</span>}
                    </p>
                    {usage.budget !== null ? (
                        <div className="mt-2 h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-label="Budget used" aria-valuenow={Math.round(used)} aria-valuemin={0} aria-valuemax={100}>
                            <div className={`h-full ${used >= 90 ? 'bg-destructive' : 'bg-primary'}`} style={{ width: `${used}%` }} />
                        </div>
                    ) : (
                        <p className="mt-1 text-sm text-warning">No monthly budget is set.</p>
                    )}
                    <dl className="mt-4 grid grid-cols-[1fr_auto] gap-y-1.5 text-sm">
                        <dt className="text-muted-foreground">Tokens in / out</dt>
                        <dd className="tabular-nums">
                            {usage.input_tokens.toLocaleString('en-US')} / {usage.output_tokens.toLocaleString('en-US')}
                        </dd>
                        <dt className="text-muted-foreground">
                            Cost per article{usage.per_article_basis === 'measured' && ' (measured)'}
                            {usage.per_article_basis === 'estimated' && ' (rough estimate)'}
                        </dt>
                        <dd className="text-right tabular-nums">{money(usage.per_article)}</dd>
                        <dt className="text-muted-foreground">Expected for {usage.planned_rest} more this month</dt>
                        <dd className="text-right tabular-nums">{money(usage.expected_rest)}</dd>
                        {usage.uncertain > 0 && (
                            <>
                                <dt className="text-muted-foreground">Held for running or unclear calls</dt>
                                <dd className="text-right tabular-nums">{money(usage.uncertain)}</dd>
                            </>
                        )}
                    </dl>
                    {usage.unpriced_calls > 0 && <p className="mt-2 text-xs text-warning">{usage.unpriced_calls} calls used a model without a known price and are not in this total.</p>}
                </Card>

                <Card className="p-5">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-semibold">Server</h2>
                        {horizon_url && (
                            <a href={horizon_url} target="_blank" rel="noreferrer" className="text-sm text-primary hover:underline">
                                Open Horizon
                            </a>
                        )}
                    </div>
                    {health.problems.length === 0 ? (
                        <p className="mt-3 flex items-center gap-2 text-sm">
                            <CheckCircle2 className="h-4 w-4 text-success" aria-hidden="true" /> {health.workers === 'unknown' ? 'No problems found. The state of the queue workers is not known.' : 'Everything is running.'}
                        </p>
                    ) : (
                        <ul className="mt-3 space-y-2 text-sm">
                            {health.problems.map((p) => (
                                <li key={p} className="flex gap-2">
                                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-warning" aria-hidden="true" /> {p}
                                </li>
                            ))}
                        </ul>
                    )}
                    <dl className="mt-4 grid grid-cols-[1fr_auto] gap-y-1.5 text-sm">
                        <dt className="text-muted-foreground">Scheduler last ran</dt>
                        <dd className="text-right">{health.last_tick_at ? inZone(health.last_tick_at, tz) : 'Never'}</dd>
                        <dt className="text-muted-foreground">Queue workers</dt>
                        <dd className="text-right capitalize">{health.workers}</dd>
                        <dt className="text-muted-foreground">Jobs waiting</dt>
                        <dd className="text-right tabular-nums">{waiting}</dd>
                    </dl>
                </Card>
            </div>

            {active.length > 0 && (
                <Card className="mb-6 overflow-hidden">
                    <h2 className="border-b border-border px-5 py-4 font-semibold">In progress</h2>
                    <RunTable runs={active} timezone={tz} empty="" />
                </Card>
            )}

            <div className="mb-6 grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="font-semibold">Next publications</h2>
                    {upcoming.length === 0 ? (
                        <p className="mt-3 text-sm text-muted-foreground">Nothing is planned yet.</p>
                    ) : (
                        <ul className="mt-2 divide-y divide-border">
                            {upcoming.map((u) => (
                                <li key={u.key} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                                    <div className="min-w-0">
                                        {u.post_id ? (
                                            <Link href={`/admin/blog/${u.post_id}/edit`} className="block truncate font-medium hover:text-primary">
                                                {u.title}
                                            </Link>
                                        ) : (
                                            <span className="block truncate">{u.title ?? <span className="text-muted-foreground">Topic chosen when it is written</span>}</span>
                                        )}
                                        <span className="text-xs text-muted-foreground">{inZone(u.at, tz)}</span>
                                    </div>
                                    <BlogStatus status={u.status} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                <Card className="p-5">
                    <h2 className="font-semibold">Views, last 30 days</h2>
                    <div className="mt-4 flex h-24 items-end gap-0.5 border-b border-border" role="img" aria-label={`${traffic.total} views in the last 30 days`}>
                        {traffic.days.map((d) => (
                            <div key={d.date} title={`${d.date}: ${d.views}`} className="flex-1 rounded-t-sm bg-primary/70" style={{ height: `${d.views ? Math.max(4, (d.views / peak) * 100) : 0}%` }} />
                        ))}
                    </div>
                    <ul className="mt-3 divide-y divide-border text-sm">
                        {traffic.top.map((p) => (
                            <li key={p.id} className="flex justify-between gap-3 py-2">
                                <Link href={`/admin/blog/${p.id}/edit`} className="truncate hover:text-primary">
                                    {p.title}
                                </Link>
                                <span className="tabular-nums text-muted-foreground">{p.views}</span>
                            </li>
                        ))}
                    </ul>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Counted by this site, without staff and known bots. Search Console is not connected, so search clicks and positions are not shown.
                    </p>
                </Card>
            </div>

            <Card className="overflow-hidden">
                <div className="flex items-center justify-between border-b border-border px-5 py-4">
                    <h2 className="font-semibold">Recent runs</h2>
                    <Link href="/admin/blog/runs" className="text-sm text-primary hover:underline">
                        All runs
                    </Link>
                </div>
                <RunTable runs={recent} timezone={tz} empty="No article has been generated yet." />
            </Card>
        </AdminLayout>
    );
}
