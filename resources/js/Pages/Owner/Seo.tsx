import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { useUserChannel } from '@/lib/realtime';
import type { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, Lock, SearchCheck, TriangleAlert, XCircle } from 'lucide-react';
import { useState } from 'react';

interface Check {
    id: string;
    label: string;
    status: 'pass' | 'warn' | 'fail';
    detail: string;
}

interface Audit {
    id: number;
    score: number | null;
    error: string | null;
    summary: { title?: string | null; description?: string | null; words?: number; response_ms?: number } | null;
    checks: Check[] | null;
    trigger: string;
    created_at: string;
}

interface ProductRow {
    id: number;
    name: string;
    slug: string;
    website_url: string;
    interval_days: number | null;
    monitor: { enabled: boolean; next_audit_at: string | null } | null;
    latest: Audit | null;
    history: { score: number | null; created_at: string }[];
}

interface Props {
    products: ProductRow[];
    limits: { per_day: number; used_today: number; plan: string };
    billing_url: string;
}

const tone = (s: number) => (s >= 80 ? 'text-success' : s >= 50 ? 'text-warning' : 'text-destructive');
const order = { fail: 0, warn: 1, pass: 2 } as const;

function StatusIcon({ status }: { status: Check['status'] }) {
    if (status === 'pass') return <CheckCircle2 className="h-4 w-4 shrink-0 text-success" aria-label="Pass" />;
    if (status === 'warn') return <TriangleAlert className="h-4 w-4 shrink-0 text-warning" aria-label="Warning" />;
    return <XCircle className="h-4 w-4 shrink-0 text-destructive" aria-label="Fail" />;
}

function Trend({ history }: { history: ProductRow['history'] }) {
    const points = history.filter((h) => h.score !== null) as { score: number; created_at: string }[];
    if (points.length < 2) return null;
    const w = 160;
    const h = 36;
    const step = w / (points.length - 1);
    const d = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${(i * step).toFixed(1)},${(h - (p.score / 100) * h).toFixed(1)}`).join(' ');
    return (
        <svg width={w} height={h} viewBox={`0 0 ${w} ${h}`} role="img" aria-label={`Score trend: ${points.map((p) => p.score).join(', ')}`} className="overflow-visible">
            <path d={d} fill="none" stroke="currentColor" strokeWidth="2" className="text-primary" strokeLinejoin="round" strokeLinecap="round" />
        </svg>
    );
}

export default function Seo({ products, limits, billing_url }: Props) {
    const { errors, auth, realtime } = usePage<PageProps<{ errors: Record<string, string> }>>().props;
    const [running, setRunning] = useState<number | null>(null);
    const [open, setOpen] = useState<number | null>(products[0]?.id ?? null);
    const left = Math.max(0, limits.per_day - limits.used_today);

    // Audits run on the queue; reload the moment one finishes.
    useUserChannel(realtime, auth?.user?.id, {
        'seo.audited': () => {
            setRunning(null);
            router.reload({ only: ['products', 'limits'] });
        },
    });

    const audit = (id: number) => {
        setRunning(id);
        router.post(`/owner/products/${id}/seo-audit`, {}, {
            preserveScroll: true,
            onError: () => setRunning(null),
            // Without realtime, poll once after a few seconds.
            onSuccess: () => {
                if (!realtime) setTimeout(() => router.reload({ only: ['products', 'limits'], onFinish: () => setRunning(null) }), 8000);
            },
        });
    };

    return (
        <OwnerLayout>
            <Head title="SEO audits" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">SEO audits</h1>
                    <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                        20 on-page checks of your product&apos;s website, saved over time. Scheduled audits alert you when the score drops.
                    </p>
                </div>
                <p className="text-sm text-muted-foreground">
                    {left} of {limits.per_day} manual audit{limits.per_day === 1 ? '' : 's'} left today ·{' '}
                    <Link href={billing_url} className="font-medium text-primary hover:underline">
                        Plans
                    </Link>
                </p>
            </div>
            {errors?.seo && (
                <p className="mb-4 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                    {errors.seo}
                </p>
            )}

            {products.length === 0 ? (
                <EmptyState icon={<SearchCheck className="h-6 w-6" aria-hidden="true" />} title="No published products yet" description="Audits are available once one of your listings is published." />
            ) : (
                <div className="space-y-4">
                    {products.map((p) => {
                        const a = p.latest;
                        const checks = [...(a?.checks ?? [])].sort((x, y) => order[x.status] - order[y.status]);
                        const counts = { pass: 0, warn: 0, fail: 0 };
                        checks.forEach((c) => counts[c.status]++);
                        return (
                            <Card key={p.id} className="p-5">
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div className="flex min-w-0 items-center gap-4">
                                        <div className={`text-3xl font-semibold tabular-nums ${a?.score != null ? tone(a.score) : 'text-muted-foreground'}`} aria-label="Latest score">
                                            {a?.score ?? '—'}
                                        </div>
                                        <div className="min-w-0">
                                            <Link href={`/products/${p.slug}`} className="font-semibold hover:underline">
                                                {p.name}
                                            </Link>
                                            <p className="truncate text-xs text-muted-foreground">{p.website_url}</p>
                                            {a && (
                                                <p className="text-xs text-muted-foreground">
                                                    {a.trigger === 'scheduled' ? 'Scheduled audit' : 'Audited'} {new Date(a.created_at).toLocaleString()}
                                                </p>
                                            )}
                                        </div>
                                        <Trend history={p.history} />
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {p.interval_days === null ? (
                                            <Link href={billing_url} className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground">
                                                <Lock className="h-3.5 w-3.5" aria-hidden="true" />
                                                Scheduled audits: Starter+
                                            </Link>
                                        ) : p.monitor?.enabled ? (
                                            <Button variant="ghost" size="sm" onClick={() => router.delete(`/owner/products/${p.id}/seo-monitor`, { preserveScroll: true })}>
                                                <CalendarClock className="mr-1 h-4 w-4" aria-hidden="true" />
                                                {p.interval_days === 1 ? 'Daily' : `Every ${p.interval_days} days`} · pause
                                            </Button>
                                        ) : (
                                            <Button variant="secondary" size="sm" onClick={() => router.post(`/owner/products/${p.id}/seo-monitor`, {}, { preserveScroll: true })}>
                                                <CalendarClock className="mr-1 h-4 w-4" aria-hidden="true" />
                                                Schedule audits
                                            </Button>
                                        )}
                                        <Button size="sm" onClick={() => audit(p.id)} disabled={running !== null || left === 0}>
                                            {running === p.id ? 'Auditing…' : a ? 'Re-run audit' : 'Run first audit'}
                                        </Button>
                                    </div>
                                </div>

                                {a?.error && <p className="mt-3 rounded-md bg-destructive/10 p-3 text-sm text-destructive">{a.error}</p>}

                                {checks.length > 0 && (
                                    <div className="mt-4">
                                        <button type="button" className="flex items-center gap-3 text-sm" onClick={() => setOpen(open === p.id ? null : p.id)} aria-expanded={open === p.id}>
                                            <Badge variant="destructive">{counts.fail} failed</Badge>
                                            <Badge variant="warning">{counts.warn} warnings</Badge>
                                            <Badge variant="success">{counts.pass} passed</Badge>
                                            <span className="font-medium text-primary">{open === p.id ? 'Hide checks' : 'Show checks'}</span>
                                        </button>
                                        {open === p.id && (
                                            <ul className="mt-3 divide-y divide-border rounded-md border border-border">
                                                {checks.map((c) => (
                                                    <li key={c.id} className="flex items-start gap-3 px-3 py-2 text-sm">
                                                        <StatusIcon status={c.status} />
                                                        <span>
                                                            <span className="font-medium">{c.label}</span>
                                                            <span className="block text-muted-foreground">{c.detail}</span>
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                )}
                            </Card>
                        );
                    })}
                </div>
            )}
        </OwnerLayout>
    );
}
