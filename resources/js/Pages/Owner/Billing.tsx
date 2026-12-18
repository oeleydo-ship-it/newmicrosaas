import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Label, NativeSelect } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { SLOT_LABELS, SLOT_SHORT } from '@/lib/billing';
import { formatDate } from '@/lib/format';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface Plan {
    key: string;
    name: string;
    tagline: string | null;
    slot: string;
    amount_minor: number;
    currency: string;
    amount_formatted: string;
    duration_days: number | null;
}

interface Props {
    plans: Plan[];
    products: { id: number; name: string; slug: string }[];
    placements: {
        id: number;
        slot: string;
        status: string;
        amount_formatted: string;
        starts_at: string | null;
        ends_at: string | null;
        product: { name: string; slug: string } | null;
    }[];
    subscriptions: {
        id: number;
        plan: string;
        status: string;
        amount_formatted: string;
        current_period_end: string | null;
        canceled_at: string | null;
    }[];
    payments: {
        id: number;
        description: string;
        status: string;
        amount_formatted: string;
        paid_at: string | null;
    }[];
    can_purchase: boolean;
    monetization_enabled: boolean;
    checkout: 'success' | 'canceled' | null;
    selected_product: number | null;
}

export default function Billing({ plans, products, placements, subscriptions, payments, can_purchase, monetization_enabled, checkout, selected_product }: Props) {
    const initialProduct = products.find((p) => p.id === selected_product) ?? products[0];
    const form = useForm({
        product_id: initialProduct ? String(initialProduct.id) : '',
        plan: plans.find((p) => p.slot === 'home')?.key ?? plans[0]?.key ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/owner/billing/checkout');
    };

    return (
        <OwnerLayout>
            <Head title="Sponsored placements" />
            <AdminFlash />
            <h1 className="text-2xl font-semibold tracking-tight">Sponsored placements</h1>
            <p className="mb-6 mt-1 text-sm text-muted-foreground">
                Put your product in front of every visitor. Sponsored spots are clearly labelled and never change organic rankings.
            </p>

            {checkout === 'success' && (
                <div className="mb-6 rounded-lg border border-success/40 bg-success/10 p-4 text-sm">
                    Payment received. Your placement goes live as soon as Stripe confirms it, usually within a minute.
                </div>
            )}
            {checkout === 'canceled' && (
                <div className="mb-6 rounded-lg border border-border bg-muted p-4 text-sm">Checkout canceled: you were not charged.</div>
            )}
            {!monetization_enabled && (
                <div className="mb-6 rounded-lg border border-border bg-muted p-4 text-sm">
                    Sponsored placements are not on sale yet. The prices below are what they will cost.
                </div>
            )}

            {plans.length === 0 ? (
                <Card className="mb-8 p-6 text-sm text-muted-foreground">No sponsored placements are offered right now.</Card>
            ) : (
                <Card className="mb-8 p-6">
                    <h2 className="mb-4 text-lg font-semibold">Sponsor a product</h2>
                    <form onSubmit={submit} className="space-y-5">
                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">Placement</legend>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {plans.map((pl) => {
                                    const selected = form.data.plan === pl.key;
                                    return (
                                        <label
                                            key={pl.key}
                                            className={`cursor-pointer rounded-lg border p-4 transition-colors ${selected ? 'border-primary bg-primary-soft/30' : 'border-border hover:bg-muted'}`}
                                        >
                                            <input
                                                type="radio"
                                                name="plan"
                                                value={pl.key}
                                                checked={selected}
                                                onChange={() => form.setData('plan', pl.key)}
                                                className="sr-only"
                                            />
                                            <div className="flex items-baseline justify-between gap-2">
                                                <span className="font-semibold">{pl.name}</span>
                                                <span className="text-lg font-semibold tabular-nums">{pl.amount_formatted}</span>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">{SLOT_LABELS[pl.slot] ?? pl.slot}</p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {pl.duration_days} days · one-off payment, no renewal
                                            </p>
                                            {pl.tagline && <p className="mt-2 text-sm">{pl.tagline}</p>}
                                        </label>
                                    );
                                })}
                            </div>
                            <FieldError message={errors.plan} />
                        </fieldset>

                        {products.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                You need a published product you own to sponsor it.{' '}
                                <Link href="/submit" className="text-primary hover:underline">
                                    Submit a product
                                </Link>{' '}
                                or claim an existing listing first.
                            </p>
                        ) : (
                            <div className="max-w-md">
                                <Label htmlFor="product_id">Product</Label>
                                <NativeSelect id="product_id" value={form.data.product_id} onChange={(e) => form.setData('product_id', e.target.value)}>
                                    {products.map((p) => (
                                        <option key={p.id} value={String(p.id)}>
                                            {p.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <FieldError message={errors.product_id} />
                            </div>
                        )}

                        <FieldError message={errors.billing} />
                        <Button type="submit" disabled={form.processing || !can_purchase || products.length === 0}>
                            {can_purchase ? 'Continue to secure checkout' : 'Not on sale yet'}
                        </Button>
                    </form>
                </Card>
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="p-5">
                    <h2 className="mb-3 text-base font-semibold">Sponsored placements</h2>
                    {placements.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No sponsored placements yet.</p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {placements.map((p) => (
                                <li key={p.id} className="flex items-center justify-between gap-2 py-2.5">
                                    <div>
                                        <span className="font-medium">{p.product?.name ?? 'Product'}</span>
                                        <span className="ml-2 text-xs text-muted-foreground">({SLOT_SHORT[p.slot] ?? p.slot})</span>
                                        {p.ends_at && (
                                            <p className="text-xs text-muted-foreground">Ends {formatDate(p.ends_at)}</p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span>{p.amount_formatted}</span>
                                        <Badge variant={p.status === 'active' ? 'primary' : 'default'}>{p.status}</Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card className="p-5">
                    <h2 className="mb-3 text-base font-semibold">Subscriptions & payments</h2>
                    {subscriptions.length === 0 && payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No billing history yet.</p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {subscriptions.map((s) => (
                                <li key={`sub-${s.id}`} className="flex items-center justify-between gap-2 py-2.5">
                                    <div>
                                        <span className="font-medium">{s.plan}</span>
                                        {s.current_period_end && (
                                            <p className="text-xs text-muted-foreground">
                                                Renews {formatDate(s.current_period_end)}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span>{s.amount_formatted}</span>
                                        <Badge variant={s.status === 'active' ? 'primary' : 'default'}>{s.status}</Badge>
                                    </div>
                                </li>
                            ))}
                            {payments.map((pay) => (
                                <li key={`pay-${pay.id}`} className="flex items-center justify-between gap-2 py-2.5">
                                    <div>
                                        <span className="font-medium">{pay.description}</span>
                                        {pay.paid_at && (
                                            <p className="text-xs text-muted-foreground">{formatDate(pay.paid_at)}</p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span>{pay.amount_formatted}</span>
                                        <Badge variant="default">{pay.status}</Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </OwnerLayout>
    );
}
