import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { SLOT_LABELS } from '@/lib/billing';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Kind = 'free' | 'subscription' | 'sponsored';

interface Features {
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

interface PlanData {
    id: number;
    key: string;
    kind: Kind;
    name: string;
    tagline: string | null;
    amount_minor: number;
    currency: string;
    interval: string | null;
    duration_days: number | null;
    slot: string | null;
    features: Partial<Features> | null;
    is_popular: boolean;
    is_active: boolean;
    sort_order: number;
}

interface Props {
    plan: PlanData | null;
    kind: Kind;
    currencies: string[];
    slots: string[];
    widget_types: string[];
    feature_catalog: Record<string, { label: string; description: string; group: string }>;
}

const DEFAULT_FEATURES: Features = {
    uptime_monitoring: false,
    uptime_interval_minutes: 15,
    uptime_monitors_max: 1,
    seo_audits: true,
    seo_audit_interval_days: null,
    seo_manual_audits_per_day: 1,
    widget_types: ['badge'],
    widget_unbranded: false,
    social_proof_features: ['upvotes', 'reviews', 'rating_summary', 'position', 'theme', 'timing'],
    social_proof_messages_max: 0,
};

const WIDGET_LABELS: Record<string, string> = { badge: 'Badge', card: 'Product card', reviews: 'Reviews wall' };

function Toggle({ id, label, checked, onChange, hint }: { id: string; label: string; checked: boolean; onChange: (v: boolean) => void; hint?: string }) {
    return (
        <label htmlFor={id} className="flex cursor-pointer items-start gap-2.5">
            <input id={id} type="checkbox" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span>
                <span className="text-sm font-medium">{label}</span>
                {hint && <span className="block text-xs text-muted-foreground">{hint}</span>}
            </span>
        </label>
    );
}

export default function PlanForm({ plan, kind, currencies, slots, widget_types, feature_catalog }: Props) {
    const isEdit = plan !== null;
    const hasFeatures = kind !== 'sponsored';
    const features: Features = { ...DEFAULT_FEATURES, ...(plan?.features ?? {}) };

    const form = useForm({
        kind,
        key: plan?.key ?? '',
        name: plan?.name ?? '',
        tagline: plan?.tagline ?? '',
        price: plan ? (plan.amount_minor / 100).toFixed(2) : kind === 'sponsored' ? '49.00' : '19.00',
        currency: plan?.currency ?? 'usd',
        interval: plan?.interval ?? 'month',
        duration_days: plan?.duration_days ?? 7,
        slot: plan?.slot ?? 'home',
        is_popular: plan?.is_popular ?? false,
        is_active: plan?.is_active ?? true,
        sort_order: plan?.sort_order ?? 10,
        features,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const f = form.data.features;
    const setFeature = <K extends keyof Features>(k: K, v: Features[K]) => form.setData('features', { ...f, [k]: v });
    const allSocial = f.social_proof_features.includes('*');
    const toggleIn = (list: string[], item: string, on: boolean) => (on ? [...new Set([...list, item])] : list.filter((x) => x !== item));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) form.put(`/admin/billing/plans/${plan.id}`);
        else form.post('/admin/billing/plans');
    };

    const title = isEdit ? `Edit ${plan.name}` : kind === 'sponsored' ? 'New sponsored placement' : 'New owner plan';

    return (
        <AdminLayout>
            <Head title={`${title} — Admin`} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {isEdit && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Plan key <code className="rounded bg-muted px-1">{plan.key}</code> cannot change: subscriptions and payments refer to it.
                        </p>
                    )}
                </div>
                <Button asChild variant="secondary">
                    <Link href="/admin/billing/plans">Back to plans</Link>
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-12">
                <div className="space-y-6 lg:col-span-7">
                    <Card className="space-y-4 p-6">
                        <h2 className="text-base font-semibold">Details</h2>
                        {!isEdit && (
                            <div>
                                <Label htmlFor="key">Plan key</Label>
                                <Input
                                    id="key"
                                    value={form.data.key}
                                    onChange={(e) => form.setData('key', e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, '_'))}
                                    placeholder={kind === 'sponsored' ? 'e.g. sponsored_home_30' : 'e.g. growth'}
                                    required
                                />
                                <p className="mt-1 text-xs text-muted-foreground">Internal ID. Lowercase letters, numbers, underscores. Can’t be changed later.</p>
                                <FieldError message={errors.key} />
                            </div>
                        )}
                        <div>
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={80} required />
                            <FieldError message={errors.name} />
                        </div>
                        <div>
                            <Label htmlFor="tagline">Short description</Label>
                            <Input id="tagline" value={form.data.tagline} onChange={(e) => form.setData('tagline', e.target.value)} maxLength={200} />
                            <FieldError message={errors.tagline} />
                        </div>

                        {kind !== 'free' && (
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <Label htmlFor="price">Price</Label>
                                    <Input
                                        id="price"
                                        type="number"
                                        inputMode="decimal"
                                        min="0.5"
                                        step="0.01"
                                        value={form.data.price}
                                        onChange={(e) => form.setData('price', e.target.value)}
                                        required
                                    />
                                    <FieldError message={errors.price} />
                                </div>
                                <div>
                                    <Label htmlFor="currency">Currency</Label>
                                    <NativeSelect id="currency" value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                                        {currencies.map((c) => (
                                            <option key={c} value={c}>
                                                {c.toUpperCase()}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                {kind === 'subscription' ? (
                                    <div>
                                        <Label htmlFor="interval">Billed every</Label>
                                        <NativeSelect id="interval" value={form.data.interval} onChange={(e) => form.setData('interval', e.target.value)}>
                                            <option value="month">Month</option>
                                            <option value="year">Year</option>
                                        </NativeSelect>
                                        <FieldError message={errors.interval} />
                                    </div>
                                ) : (
                                    <div>
                                        <Label htmlFor="duration_days">Runs for (days)</Label>
                                        <Input
                                            id="duration_days"
                                            type="number"
                                            min={1}
                                            max={365}
                                            value={form.data.duration_days}
                                            onChange={(e) => form.setData('duration_days', Number(e.target.value))}
                                            required
                                        />
                                        <FieldError message={errors.duration_days} />
                                    </div>
                                )}
                            </div>
                        )}

                        {kind === 'sponsored' && (
                            <div>
                                <Label htmlFor="slot">Where it shows</Label>
                                <NativeSelect id="slot" value={form.data.slot} onChange={(e) => form.setData('slot', e.target.value)}>
                                    {slots.map((s) => (
                                        <option key={s} value={s}>
                                            {SLOT_LABELS[s] ?? s}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <p className="mt-1 text-xs text-muted-foreground">Up to 3 sponsored products show in each slot at a time, newest first.</p>
                                <FieldError message={errors.slot} />
                            </div>
                        )}
                    </Card>

                    {hasFeatures && (
                        <Card className="space-y-5 p-6">
                            <div>
                                <h2 className="text-base font-semibold">What this plan includes</h2>
                                <p className="text-sm text-muted-foreground">
                                    {kind === 'free'
                                        ? 'Every product owner gets these, with or without a paid plan.'
                                        : 'Owners on this plan get these on top of the free plan.'}
                                </p>
                            </div>

                            <section className="space-y-3">
                                <h3 className="text-sm font-semibold">Uptime monitoring</h3>
                                <Toggle id="uptime" label="Website uptime monitoring" checked={f.uptime_monitoring} onChange={(v) => setFeature('uptime_monitoring', v)} />
                                {f.uptime_monitoring && (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <Label htmlFor="uptime_interval">Check every (minutes)</Label>
                                            <Input id="uptime_interval" type="number" min={1} max={1440} value={f.uptime_interval_minutes ?? 15} onChange={(e) => setFeature('uptime_interval_minutes', Number(e.target.value))} />
                                            <FieldError message={errors['features.uptime_interval_minutes']} />
                                        </div>
                                        <div>
                                            <Label htmlFor="uptime_max">Monitors</Label>
                                            <Input id="uptime_max" type="number" min={0} max={1000} value={f.uptime_monitors_max} onChange={(e) => setFeature('uptime_monitors_max', Number(e.target.value))} />
                                            <FieldError message={errors['features.uptime_monitors_max']} />
                                        </div>
                                    </div>
                                )}
                            </section>

                            <section className="space-y-3 border-t border-border pt-4">
                                <h3 className="text-sm font-semibold">SEO audits</h3>
                                <Toggle id="seo" label="SEO audits of owned listings" checked={f.seo_audits} onChange={(v) => setFeature('seo_audits', v)} />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="seo_interval">Scheduled audit every (days)</Label>
                                        <Input
                                            id="seo_interval"
                                            type="number"
                                            min={1}
                                            max={90}
                                            placeholder="No scheduled audits"
                                            value={f.seo_audit_interval_days ?? ''}
                                            onChange={(e) => setFeature('seo_audit_interval_days', e.target.value === '' ? null : Number(e.target.value))}
                                        />
                                        <FieldError message={errors['features.seo_audit_interval_days']} />
                                    </div>
                                    <div>
                                        <Label htmlFor="seo_manual">Manual audits per day</Label>
                                        <Input id="seo_manual" type="number" min={0} max={1000} value={f.seo_manual_audits_per_day} onChange={(e) => setFeature('seo_manual_audits_per_day', Number(e.target.value))} />
                                        <FieldError message={errors['features.seo_manual_audits_per_day']} />
                                    </div>
                                </div>
                            </section>

                            <section className="space-y-3 border-t border-border pt-4">
                                <h3 className="text-sm font-semibold">Embeddable widget</h3>
                                <div className="flex flex-wrap gap-4">
                                    {widget_types.map((w) => (
                                        <Toggle
                                            key={w}
                                            id={`widget-${w}`}
                                            label={WIDGET_LABELS[w] ?? w}
                                            checked={w === 'badge' || f.widget_types.includes(w)}
                                            onChange={(v) => w !== 'badge' && setFeature('widget_types', toggleIn(f.widget_types, w, v))}
                                            hint={w === 'badge' ? 'Always included' : undefined}
                                        />
                                    ))}
                                </div>
                                <Toggle id="unbranded" label="Hide the “Featured on” credit line" checked={f.widget_unbranded} onChange={(v) => setFeature('widget_unbranded', v)} />
                            </section>

                            <section className="space-y-3 border-t border-border pt-4">
                                <h3 className="text-sm font-semibold">Social proof popups</h3>
                                <Toggle
                                    id="sp-all"
                                    label="Every social proof feature, including future ones"
                                    checked={allSocial}
                                    onChange={(v) => setFeature('social_proof_features', v ? ['*'] : DEFAULT_FEATURES.social_proof_features)}
                                />
                                {!allSocial && (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {Object.entries(feature_catalog).map(([key, meta]) => (
                                            <Toggle
                                                key={key}
                                                id={`sp-${key}`}
                                                label={meta.label}
                                                hint={meta.description}
                                                checked={f.social_proof_features.includes(key)}
                                                onChange={(v) => setFeature('social_proof_features', toggleIn(f.social_proof_features, key, v))}
                                            />
                                        ))}
                                    </div>
                                )}
                                <div className="max-w-xs">
                                    <Label htmlFor="sp_messages">Custom announcements per widget</Label>
                                    <Input id="sp_messages" type="number" min={0} max={500} value={f.social_proof_messages_max} onChange={(e) => setFeature('social_proof_messages_max', Number(e.target.value))} />
                                    <FieldError message={errors['features.social_proof_messages_max']} />
                                </div>
                            </section>
                        </Card>
                    )}
                </div>

                <div className="space-y-6 lg:col-span-5">
                    <Card className="space-y-4 p-6 lg:sticky lg:top-20">
                        <h2 className="text-base font-semibold">Visibility</h2>
                        {kind !== 'free' && (
                            <Toggle
                                id="active"
                                label="On sale"
                                hint="Hidden plans can’t be bought, but current subscribers keep them."
                                checked={form.data.is_active}
                                onChange={(v) => form.setData('is_active', v)}
                            />
                        )}
                        {kind === 'subscription' && (
                            <Toggle id="popular" label="Highlight as “Most popular”" checked={form.data.is_popular} onChange={(v) => form.setData('is_popular', v)} />
                        )}
                        <div className="max-w-[10rem]">
                            <Label htmlFor="sort_order">Display order</Label>
                            <Input id="sort_order" type="number" min={0} max={1000} value={form.data.sort_order} onChange={(e) => form.setData('sort_order', Number(e.target.value))} />
                            <p className="mt-1 text-xs text-muted-foreground">Lower shows first.</p>
                        </div>
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {form.processing ? 'Saving…' : isEdit ? 'Save plan' : 'Create plan'}
                        </Button>
                    </Card>
                </div>
            </form>
        </AdminLayout>
    );
}
