import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { useUserChannel } from '@/lib/realtime';
import type { PageProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Activity, Check, CreditCard, Megaphone, Minus, SearchCheck, Sparkles } from 'lucide-react';
import { useState } from 'react';

interface PlanFeatureSet {
    plan: string;
    uptime_monitoring: boolean;
    uptime_interval_minutes: number | null;
    uptime_monitors_max: number;
    seo_audits: boolean;
    seo_audit_interval_days: number | null;
    seo_manual_audits_per_day: number;
    widget_types: string[];
    widget_unbranded: boolean;
    social_proof_features: string[];
    social_proof_messages_max: number;
}

interface Plan {
    key: string;
    name: string;
    tagline: string;
    amount_formatted: string;
    interval: string;
    popular: boolean;
    features: PlanFeatureSet;
}

interface Subscription {
    id: number;
    plan: string;
    plan_name: string;
    status: string;
    amount_formatted: string;
    current_period_end: string | null;
    cancel_at_period_end: boolean;
}

interface Payment {
    id: number;
    description: string;
    status: string;
    amount_formatted: string;
    paid_at: string | null;
}

interface Props {
    plans: Plan[];
    feature_catalog: Record<string, { label: string; description: string; group: string }>;
    current: { plan: string; features: PlanFeatureSet; subscription: Subscription | null };
    usage: { products: number; uptime_monitors: number; seo_audits_today: number; social_proof_widgets: number };
    payments: Payment[];
    can_purchase: boolean;
    monetization_enabled: boolean;
    has_billing_account: boolean;
    checkout: 'success' | 'canceled' | null;
}

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '—');

const every = (n: number | null, unit: string) => (n === null ? null : n === 1 ? `every ${unit}` : `every ${n} ${unit}s`);

function planRows(f: PlanFeatureSet, catalogCount: number) {
    return [
        { group: 'Uptime', ok: f.uptime_monitoring, text: f.uptime_monitoring ? `${f.uptime_monitors_max} website${f.uptime_monitors_max === 1 ? '' : 's'}, checked ${every(f.uptime_interval_minutes, 'minute')}` : 'Uptime monitoring' },
        { group: 'SEO', ok: f.seo_audits, text: `${f.seo_manual_audits_per_day} SEO audit${f.seo_manual_audits_per_day === 1 ? '' : 's'} a day` },
        { group: 'SEO', ok: f.seo_audit_interval_days !== null, text: f.seo_audit_interval_days !== null ? `Scheduled re-audits ${every(f.seo_audit_interval_days, 'day')} + drop alerts` : 'Scheduled SEO re-audits' },
        { group: 'Social proof', ok: true, text: `${f.social_proof_features.length} of ${catalogCount} social-proof features` },
        { group: 'Social proof', ok: f.social_proof_features.includes('realtime'), text: 'Real-time popups (instant, WebSockets)' },
        { group: 'Social proof', ok: f.social_proof_messages_max > 0, text: f.social_proof_messages_max > 0 ? `${f.social_proof_messages_max} custom announcements` : 'Custom announcements' },
        { group: 'Widgets', ok: f.widget_types.length > 1, text: `Embeds: ${f.widget_types.join(', ')}` },
        { group: 'Widgets', ok: f.widget_unbranded, text: 'Remove "verified by" branding' },
    ];
}

function Meter({ label, used, max, icon }: { label: string; used: number; max: number | null; icon: React.ReactNode }) {
    const pct = max ? Math.min(100, Math.round((used / max) * 100)) : 0;
    return (
        <div className="rounded-lg border border-border p-4">
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                {icon}
                {label}
            </div>
            <p className="mt-1 text-xl font-semibold">
                {used}
                {max !== null && <span className="text-sm font-normal text-muted-foreground"> / {max}</span>}
            </p>
            {max !== null && max > 0 && (
                <div className="mt-2 h-1.5 rounded-full bg-muted" aria-hidden="true">
                    <div className={`h-full rounded-full ${pct >= 100 ? 'bg-destructive' : 'bg-primary'}`} style={{ width: `${pct}%` }} />
                </div>
            )}
        </div>
    );
}

export default function Billing({ plans, feature_catalog, current, usage, payments, can_purchase, monetization_enabled, has_billing_account, checkout }: Props) {
    const { errors, auth, realtime } = usePage<PageProps<{ errors: Record<string, string> }>>().props;
    const [busy, setBusy] = useState<string | null>(null);
    const catalogCount = Object.keys(feature_catalog).length;
    const sub = current.subscription;
    const unlocked = current.plan === 'unlocked' || current.plan === 'admin';
    const currentName = unlocked ? (current.plan === 'admin' ? 'Admin (all features)' : 'All features unlocked') : (plans.find((p) => p.key === current.plan)?.name ?? 'Free');

    // Stripe's webhook lands a moment after checkout: refresh as soon as the server says the plan changed.
    useUserChannel(realtime, auth?.user?.id, { 'billing.updated': () => router.reload() });

    const post = (url: string, data: Record<string, string> = {}, key = url) => {
        setBusy(key);
        router.post(url, data, { preserveScroll: true, onFinish: () => setBusy(null) });
    };

    return (
        <DashboardLayout>
            <Head title="Billing & plans" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Billing &amp; plans</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Uptime monitoring, SEO audits and social proof for the products you own.</p>
                </div>
                {has_billing_account && can_purchase && (
                    <Button variant="secondary" onClick={() => post('/dashboard/billing/portal', {}, 'portal')} disabled={busy !== null}>
                        <CreditCard className="mr-2 h-4 w-4" aria-hidden="true" />
                        Manage billing
                    </Button>
                )}
            </div>

            {checkout === 'success' && (
                <p className="mb-4 rounded-md border border-success/30 bg-success/10 p-3 text-sm text-success" role="status">
                    Payment received. Your plan switches on as soon as Stripe confirms it (usually a few seconds); this page updates by itself.
                </p>
            )}
            {checkout === 'canceled' && <p className="mb-4 rounded-md border border-border bg-muted p-3 text-sm">Checkout canceled. You were not charged.</p>}
            {errors?.billing && (
                <p className="mb-4 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                    {errors.billing}
                </p>
            )}
            {!monetization_enabled && (
                <p className="mb-4 flex items-start gap-2 rounded-md border border-primary/30 bg-primary-soft p-3 text-sm text-foreground">
                    <Sparkles className="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                    Paid plans aren&apos;t on sale yet, so every feature below is unlocked for free. Enjoy!
                </p>
            )}

            <Card className="mb-6 p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Current plan</p>
                        <p className="mt-1 flex items-center gap-2 text-xl font-semibold">
                            {sub ? sub.plan_name : currentName}
                            {sub && <Badge variant={sub.status === 'active' ? 'success' : 'warning'}>{sub.status.replace('_', ' ')}</Badge>}
                            {sub?.cancel_at_period_end && <Badge variant="outline">Ends {date(sub.current_period_end)}</Badge>}
                        </p>
                        {sub && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {sub.amount_formatted}/month ·{' '}
                                {sub.cancel_at_period_end ? `access until ${date(sub.current_period_end)}` : `renews ${date(sub.current_period_end)}`}
                            </p>
                        )}
                    </div>
                    {sub && can_purchase && (
                        <div>
                            {sub.cancel_at_period_end ? (
                                <Button onClick={() => post(`/dashboard/billing/subscriptions/${sub.id}/resume`)} disabled={busy !== null}>
                                    Keep my plan
                                </Button>
                            ) : (
                                <Button
                                    variant="secondary"
                                    onClick={() => {
                                        if (window.confirm(`Cancel ${sub.plan_name}? You keep it until ${date(sub.current_period_end)}.`)) {
                                            post(`/dashboard/billing/subscriptions/${sub.id}/cancel`);
                                        }
                                    }}
                                    disabled={busy !== null}
                                >
                                    Cancel plan
                                </Button>
                            )}
                        </div>
                    )}
                </div>
                <div className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Meter label="Products you own" used={usage.products} max={null} icon={<Sparkles className="h-4 w-4" aria-hidden="true" />} />
                    <Meter label="Uptime monitors" used={usage.uptime_monitors} max={current.features.uptime_monitors_max} icon={<Activity className="h-4 w-4" aria-hidden="true" />} />
                    <Meter label="SEO audits today" used={usage.seo_audits_today} max={current.features.seo_manual_audits_per_day} icon={<SearchCheck className="h-4 w-4" aria-hidden="true" />} />
                    <Meter label="Social-proof widgets" used={usage.social_proof_widgets} max={null} icon={<Megaphone className="h-4 w-4" aria-hidden="true" />} />
                </div>
                <div className="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <Link href="/owner/uptime" className="font-medium text-primary hover:underline">Uptime monitoring →</Link>
                    <Link href="/owner/seo" className="font-medium text-primary hover:underline">SEO audits →</Link>
                    <Link href="/owner/social-proof" className="font-medium text-primary hover:underline">Social proof →</Link>
                </div>
            </Card>

            <h2 className="mb-3 text-lg font-semibold">Plans</h2>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                {plans.map((plan) => {
                    const isCurrent = sub ? sub.plan === plan.key : !unlocked && plan.key === 'free';
                    return (
                        <Card key={plan.key} className={`relative flex flex-col p-5 ${plan.popular ? 'border-primary ring-1 ring-primary' : ''}`}>
                            {plan.popular && <Badge variant="primary" className="absolute -top-2.5 left-5">Most popular</Badge>}
                            <h3 className="text-base font-semibold">{plan.name}</h3>
                            <p className="mt-1 min-h-10 text-sm text-muted-foreground">{plan.tagline}</p>
                            <p className="mt-3 text-3xl font-semibold">
                                {plan.amount_formatted}
                                <span className="text-sm font-normal text-muted-foreground">/{plan.interval}</span>
                            </p>
                            <ul className="mt-4 flex-1 space-y-2 text-sm">
                                {planRows(plan.features, catalogCount).map((row) => (
                                    <li key={row.text} className={`flex items-start gap-2 ${row.ok ? '' : 'text-muted-foreground'}`}>
                                        {row.ok ? <Check className="mt-0.5 h-4 w-4 shrink-0 text-success" aria-hidden="true" /> : <Minus className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />}
                                        <span>
                                            <span className="sr-only">{row.ok ? 'Included: ' : 'Not included: '}</span>
                                            {row.text}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <div className="mt-5">
                                {isCurrent ? (
                                    <Button variant="secondary" className="w-full" disabled>
                                        Current plan
                                    </Button>
                                ) : plan.key === 'free' ? null : (
                                    <Button
                                        className="w-full"
                                        variant={plan.popular ? 'primary' : 'secondary'}
                                        disabled={!can_purchase || sub !== null || busy !== null}
                                        onClick={() => post('/dashboard/billing/checkout', { plan: plan.key }, plan.key)}
                                    >
                                        {busy === plan.key ? 'Opening checkout…' : `Choose ${plan.name}`}
                                    </Button>
                                )}
                                {sub && !isCurrent && plan.key !== 'free' && can_purchase && (
                                    <p className="mt-2 text-xs text-muted-foreground">Switch plans from “Manage billing”.</p>
                                )}
                            </div>
                        </Card>
                    );
                })}
            </div>
            <p className="mt-3 text-xs text-muted-foreground">Prices in USD, billed monthly through Stripe. Cancel any time; you keep the plan until the end of the period.</p>

            <details className="mt-8 rounded-lg border border-border p-4">
                <summary className="cursor-pointer text-sm font-semibold">What&apos;s in social proof? ({catalogCount} features)</summary>
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full min-w-[640px] text-sm">
                        <thead>
                            <tr className="border-b border-border text-left">
                                <th className="py-2 pr-4 font-medium">Feature</th>
                                {plans.map((p) => (
                                    <th key={p.key} className="px-2 py-2 text-center font-medium">
                                        {p.name}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {Object.entries(feature_catalog).map(([key, f]) => (
                                <tr key={key} className="border-b border-border/60">
                                    <td className="py-2 pr-4">
                                        <span className="font-medium">{f.label}</span>
                                        <span className="block text-xs text-muted-foreground">{f.description}</span>
                                    </td>
                                    {plans.map((p) => (
                                        <td key={p.key} className="px-2 py-2 text-center">
                                            {p.features.social_proof_features.includes(key) ? (
                                                <Check className="mx-auto h-4 w-4 text-success" aria-label="Included" />
                                            ) : (
                                                <Minus className="mx-auto h-4 w-4 text-muted-foreground" aria-label="Not included" />
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>

            <h2 className="mb-3 mt-8 text-lg font-semibold">Payments</h2>
            {payments.length === 0 ? (
                <p className="text-sm text-muted-foreground">No payments yet.</p>
            ) : (
                <Card className="divide-y divide-border">
                    {payments.map((p) => (
                        <div key={p.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                            <span className="font-medium">{p.description}</span>
                            <span className="flex items-center gap-3 text-muted-foreground">
                                {date(p.paid_at)}
                                <Badge variant={p.status === 'succeeded' ? 'success' : 'outline'}>{p.status}</Badge>
                                <span className="font-semibold text-foreground">{p.amount_formatted}</span>
                            </span>
                        </div>
                    ))}
                </Card>
            )}
        </DashboardLayout>
    );
}
