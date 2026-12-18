import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { SLOT_SHORT } from '@/lib/billing';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, EyeOff, Pencil, Plus, Trash2 } from 'lucide-react';

interface Plan {
    id: number;
    key: string;
    kind: 'free' | 'subscription' | 'sponsored';
    name: string;
    tagline: string | null;
    amount_formatted: string;
    interval: string | null;
    duration_days: number | null;
    slot: string | null;
    is_popular: boolean;
    is_active: boolean;
    subscribers: number;
}

interface Props {
    plans: Plan[];
    active_placements: { home: number; directory: number };
    monetization_enabled: boolean;
    stripe_configured: boolean;
}

function PlanRow({ plan }: { plan: Plan }) {
    const price =
        plan.kind === 'free'
            ? 'Free'
            : plan.kind === 'sponsored'
              ? `${plan.amount_formatted} / ${plan.duration_days} days`
              : `${plan.amount_formatted} / ${plan.interval}`;

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{plan.name}</span>
                    <code className="rounded bg-muted px-1 text-xs text-muted-foreground">{plan.key}</code>
                    {plan.is_popular && <Badge variant="primary">Most popular</Badge>}
                    {!plan.is_active && <Badge variant="warning">Hidden</Badge>}
                    {plan.slot && <Badge variant="outline">{SLOT_SHORT[plan.slot] ?? plan.slot}</Badge>}
                </div>
                {plan.tagline && <p className="mt-0.5 text-sm text-muted-foreground">{plan.tagline}</p>}
            </div>
            <div className="flex items-center gap-3">
                <span className="text-sm font-semibold tabular-nums">{price}</span>
                {plan.kind === 'subscription' && (
                    <span className="text-xs text-muted-foreground">{plan.subscribers} subscribed</span>
                )}
                <Button asChild size="sm" variant="secondary">
                    <Link href={`/admin/billing/plans/${plan.id}/edit`}>
                        <Pencil className="mr-1 h-3.5 w-3.5" aria-hidden="true" />
                        Edit
                    </Link>
                </Button>
                {plan.kind !== 'free' && (
                    <>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={plan.is_active ? `Hide ${plan.name}` : `Put ${plan.name} on sale`}
                            title={plan.is_active ? 'Hide from new buyers' : 'Put on sale'}
                            onClick={() => router.post(`/admin/billing/plans/${plan.id}/toggle`, {}, { preserveScroll: true })}
                        >
                            {plan.is_active ? <EyeOff className="h-4 w-4" aria-hidden="true" /> : <Eye className="h-4 w-4" aria-hidden="true" />}
                        </Button>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label={`Delete ${plan.name}`}
                            onClick={() => {
                                if (window.confirm(`Delete the plan “${plan.name}”? This cannot be undone.`)) {
                                    router.delete(`/admin/billing/plans/${plan.id}`, { preserveScroll: true });
                                }
                            }}
                        >
                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                        </Button>
                    </>
                )}
            </div>
        </li>
    );
}

export default function Plans({ plans, active_placements, monetization_enabled, stripe_configured }: Props) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const ownerPlans = plans.filter((p) => p.kind !== 'sponsored');
    const sponsored = plans.filter((p) => p.kind === 'sponsored');

    return (
        <AdminLayout>
            <Head title="Plans & pricing — Admin" />
            <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Plans & pricing</h1>
                    <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                        What product owners can buy: monthly plans that unlock social proof, uptime and SEO features, and one-off sponsored
                        placements. Price changes apply to new purchases; existing subscribers keep their price.
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <a href="/pricing" target="_blank" rel="noopener noreferrer">
                        View public pricing page
                    </a>
                </Button>
            </div>

            {(!monetization_enabled || !stripe_configured) && (
                <Card className="mb-6 border-warning/40 bg-warning/5 p-4 text-sm">
                    <p className="font-medium">Nothing can be bought yet.</p>
                    <ul className="mt-1 list-disc pl-5 text-muted-foreground">
                        {!monetization_enabled && (
                            <li>
                                Monetization is off: turn it on in{' '}
                                <Link href="/admin/settings?tab=payment" className="text-primary hover:underline">
                                    Settings → Payment Gateway
                                </Link>
                                . While it is off, every owner gets all features for free.
                            </li>
                        )}
                        {!stripe_configured && <li>Stripe is not connected: add the Stripe secret key and webhook secret in Settings → Payment Gateway.</li>}
                    </ul>
                </Card>
            )}
            <FieldError message={errors?.plan} />

            <Card className="mb-6 p-5">
                <div className="mb-2 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Owner plans</h2>
                    <Button asChild size="sm">
                        <Link href="/admin/billing/plans/create?kind=subscription">
                            <Plus className="mr-1 h-4 w-4" aria-hidden="true" />
                            New plan
                        </Link>
                    </Button>
                </div>
                <p className="text-sm text-muted-foreground">Shown on the pricing page and in Dashboard → Billing & plans. Features come from the plan’s settings.</p>
                <ul className="mt-2 divide-y divide-border">
                    {ownerPlans.map((p) => (
                        <PlanRow key={p.id} plan={p} />
                    ))}
                </ul>
            </Card>

            <Card className="p-5">
                <div className="mb-2 flex items-center justify-between">
                    <h2 className="text-base font-semibold">Sponsored placements</h2>
                    <Button asChild size="sm">
                        <Link href="/admin/billing/plans/create?kind=sponsored">
                            <Plus className="mr-1 h-4 w-4" aria-hidden="true" />
                            New placement
                        </Link>
                    </Button>
                </div>
                <p className="text-sm text-muted-foreground">
                    One-off purchases that show a product in a labelled Sponsored row. Live now: {active_placements.home} on the homepage,{' '}
                    {active_placements.directory} in the directory.{' '}
                    <Link href="/admin/featured" className="text-primary hover:underline">
                        See all placements
                    </Link>
                </p>
                {sponsored.length === 0 ? (
                    <p className="mt-3 text-sm text-muted-foreground">No sponsored placements offered.</p>
                ) : (
                    <ul className="mt-2 divide-y divide-border">
                        {sponsored.map((p) => (
                            <PlanRow key={p.id} plan={p} />
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}
