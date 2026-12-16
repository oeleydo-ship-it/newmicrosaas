import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Label, NativeSelect } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { formatDate } from '@/lib/format';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface Plan {
    key: string;
    name: string;
    slot: string;
    amount_minor: number;
    currency: string;
    amount_formatted: string;
    duration_days: number | null;
    interval: string | null;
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
}

export default function Billing({ plans, products, placements, subscriptions, payments }: Props) {
    const form = useForm({
        product_id: products[0] ? String(products[0].id) : '',
        plan: plans[0]?.key ?? 'sponsored_home',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/owner/billing/checkout');
    };

    return (
        <OwnerLayout>
            <Head title="Owner Billing & Sponsored Placements" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Billing & Sponsored Placements</h1>

            {products.length > 0 && plans.length > 0 && (
                <Card className="mb-8 p-6">
                    <h2 className="mb-4 text-lg font-semibold">Sponsor a product</h2>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="product_id">Product</Label>
                                <NativeSelect
                                    id="product_id"
                                    value={form.data.product_id}
                                    onChange={(e) => form.setData('product_id', e.target.value)}
                                >
                                    {products.map((p) => (
                                        <option key={p.id} value={String(p.id)}>
                                            {p.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor="plan">Placement plan</Label>
                                <NativeSelect
                                    id="plan"
                                    value={form.data.plan}
                                    onChange={(e) => form.setData('plan', e.target.value)}
                                >
                                    {plans.map((pl) => (
                                        <option key={pl.key} value={pl.key}>
                                            {pl.name} — {pl.amount_formatted}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Continue to checkout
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
                                        <span className="ml-2 text-xs text-muted-foreground">({p.slot})</span>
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
