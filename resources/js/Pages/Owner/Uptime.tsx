import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { useUserChannel } from '@/lib/realtime';
import type { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Activity, Lock } from 'lucide-react';

interface Check {
    is_up: boolean;
    status_code: number | null;
    response_ms: number | null;
    checked_at: string;
}

interface Monitor {
    enabled: boolean;
    url: string;
    status: 'up' | 'down' | 'unknown';
    last_status_code: number | null;
    last_response_ms: number | null;
    last_error: string | null;
    last_checked_at: string | null;
    status_changed_at: string | null;
    uptime_24h: number | null;
    uptime_7d: number | null;
    uptime_30d: number | null;
    recent: Check[];
}

interface ProductRow {
    id: number;
    name: string;
    slug: string;
    website_url: string;
    published: boolean;
    entitled: boolean;
    interval_minutes: number | null;
    monitor: Monitor | null;
}

const pct = (v: number | null) => (v === null ? '—' : `${v}%`);

function StatusBadge({ monitor }: { monitor: Monitor }) {
    if (!monitor.enabled) return <Badge variant="outline">Paused</Badge>;
    if (monitor.status === 'up') return <Badge variant="success">● Up</Badge>;
    if (monitor.status === 'down') return <Badge variant="destructive">● Down</Badge>;
    return <Badge>Waiting for first check</Badge>;
}

export default function Uptime({ products, billing_url }: { products: ProductRow[]; billing_url: string | null }) {
    const { errors, auth, realtime } = usePage<PageProps<{ errors: Record<string, string> }>>().props;
    // Each finished check is pushed over Reverb: refresh the numbers in place.
    useUserChannel(realtime, auth?.user?.id, { 'uptime.checked': () => router.reload({ only: ['products'] }) });
    const enable = (id: number) => router.post(`/owner/products/${id}/uptime`, {}, { preserveScroll: true });
    const disable = (id: number) => router.delete(`/owner/products/${id}/uptime`, { preserveScroll: true });

    return (
        <OwnerLayout>
            <Head title="Uptime monitoring" />
            <AdminFlash />
            <div className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight">Uptime monitoring</h1>
                <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                    We check your product&apos;s website on a schedule, email you when it goes down or recovers, and show a live{' '}
                    <span className="font-medium text-foreground">Status: UP</span> badge on your public listing and widget.
                </p>
            </div>
            {errors?.uptime && <p className="mb-4 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive">{errors.uptime}</p>}

            {products.length === 0 ? (
                <EmptyState
                    icon={<Activity className="h-6 w-6" aria-hidden="true" />}
                    title="No products yet"
                    description="Claim your product listing (or launch a new one) to monitor its website."
                />
            ) : (
                <div className="space-y-4">
                    {products.map((p) => (
                        <Card key={p.id} className="p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        <Link href={`/products/${p.slug}`} className="text-base font-semibold hover:underline">
                                            {p.name}
                                        </Link>
                                        {p.monitor && <StatusBadge monitor={p.monitor} />}
                                    </div>
                                    <p className="mt-0.5 truncate text-xs text-muted-foreground">{p.monitor?.url ?? p.website_url}</p>
                                </div>
                                <div className="flex items-center gap-2">
                                    {!p.published ? (
                                        <span className="text-xs text-muted-foreground">Available once the listing is published</span>
                                    ) : !p.entitled ? (
                                        <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                            <Lock className="h-4 w-4" aria-hidden="true" />
                                            Starter plan and up
                                            {billing_url && (
                                                <Button asChild size="sm">
                                                    <Link href={billing_url}>Upgrade</Link>
                                                </Button>
                                            )}
                                        </span>
                                    ) : p.monitor?.enabled ? (
                                        <Button variant="secondary" size="sm" onClick={() => disable(p.id)}>
                                            Pause monitoring
                                        </Button>
                                    ) : (
                                        <Button size="sm" onClick={() => enable(p.id)}>
                                            {p.monitor ? 'Resume monitoring' : 'Start monitoring'}
                                        </Button>
                                    )}
                                </div>
                            </div>

                            {p.monitor && (
                                <>
                                    <dl className="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">Uptime 24h</dt>
                                            <dd className="font-semibold">{pct(p.monitor.uptime_24h)}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">Uptime 7d</dt>
                                            <dd className="font-semibold">{pct(p.monitor.uptime_7d)}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">Uptime 30d</dt>
                                            <dd className="font-semibold">{pct(p.monitor.uptime_30d)}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">Response</dt>
                                            <dd className="font-semibold">{p.monitor.last_response_ms !== null ? `${p.monitor.last_response_ms} ms` : '—'}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">Last check</dt>
                                            <dd className="font-semibold">
                                                {p.monitor.last_checked_at ? new Date(p.monitor.last_checked_at).toLocaleTimeString() : '—'}
                                            </dd>
                                        </div>
                                    </dl>
                                    {p.monitor.recent.length > 0 && (
                                        <div className="mt-4">
                                            <div className="flex h-8 items-end gap-[2px]" aria-label="Recent checks, oldest first">
                                                {p.monitor.recent.map((c) => (
                                                    <span
                                                        key={c.checked_at}
                                                        title={`${new Date(c.checked_at).toLocaleString()} · ${c.is_up ? 'up' : 'down'}${c.status_code ? ` · HTTP ${c.status_code}` : ''}${c.response_ms !== null ? ` · ${c.response_ms} ms` : ''}`}
                                                        className={`h-full w-1.5 rounded-sm ${c.is_up ? 'bg-emerald-500' : 'bg-red-500'}`}
                                                    />
                                                ))}
                                            </div>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Last {p.monitor.recent.length} checks{p.interval_minutes ? `, every ${p.interval_minutes} min` : ''}
                                                {p.monitor.last_error ? ` · last error: ${p.monitor.last_error}` : ''}
                                            </p>
                                        </div>
                                    )}
                                </>
                            )}
                        </Card>
                    ))}
                </div>
            )}
        </OwnerLayout>
    );
}
