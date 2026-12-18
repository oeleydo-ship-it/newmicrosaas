import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Check, Copy, Lock, Megaphone, Plus, Radio, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

type Source = 'upvotes' | 'reviews' | 'bookmarks' | 'live_visitors' | 'activity_stats' | 'rating_summary' | 'custom_messages' | 'uptime_status';

interface Settings {
    sources: Record<Source, boolean>;
    realtime: boolean;
    position: 'bottom-left' | 'bottom-right' | 'top-left' | 'top-right';
    theme: 'light' | 'dark' | 'auto';
    accent: string;
    timing: { initial_delay: number; display: number; gap: number; max_per_visit: number; loop: boolean };
    show_on_mobile: boolean;
    allow_dismiss: boolean;
    include_paths: string[];
    exclude_paths: string[];
    allowed_domains: string[];
    messages: { text: string; url: string | null }[];
    lookback_days: number;
}

interface Stats {
    totals: { views: number; impressions: number; clicks: number; ctr: number | null };
    days: { day: string; views: number; impressions: number; clicks: number }[];
}

interface ActivityItem {
    id: number;
    type: string;
    actor?: string;
    rating?: number;
    text?: string;
    at: string;
}

interface ProductRow {
    id: number;
    name: string;
    slug: string;
    allowed_features: string[];
    messages_max: number;
    unbranded: boolean;
    plan: string;
    widget: null | {
        enabled: boolean;
        public_key: string;
        settings: Settings;
        script_url: string;
        preview_url: string;
        stats: Stats;
        recent: ActivityItem[];
    };
}

interface Props {
    products: ProductRow[];
    feature_catalog: Record<string, { label: string; description: string; group: string }>;
    defaults: Settings;
    realtime_available: boolean;
    billing_url: string;
    monetization_enabled: boolean;
}

const SOURCES: Source[] = ['upvotes', 'reviews', 'bookmarks', 'live_visitors', 'activity_stats', 'rating_summary', 'custom_messages', 'uptime_status'];
const TABS = ['Notifications', 'Design', 'Timing', 'Targeting', 'Messages'] as const;
type Tab = (typeof TABS)[number];

function Locked({ billing }: { billing: string }) {
    return (
        <Link href={billing} className="inline-flex items-center">
            <Badge variant="outline">
                <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                Upgrade
            </Badge>
        </Link>
    );
}

function Toggle({ checked, onChange, disabled, label, description, extra }: { checked: boolean; onChange: (v: boolean) => void; disabled?: boolean; label: string; description?: string; extra?: React.ReactNode }) {
    return (
        <label className={`flex items-start gap-3 rounded-md border border-border p-3 text-sm ${disabled ? 'opacity-60' : 'cursor-pointer hover:bg-muted/40'}`}>
            <input type="checkbox" className="mt-0.5 h-4 w-4 accent-[hsl(var(--primary))]" checked={checked && !disabled} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2 font-medium">
                    {label}
                    {extra}
                </span>
                {description && <span className="block text-muted-foreground">{description}</span>}
            </span>
        </label>
    );
}

const lines = (v: string) => v.split('\n').map((s) => s.trim()).filter(Boolean);

function activityLabel(a: ActivityItem, name: string) {
    if (a.type === 'upvote') return `Someone upvoted ${name}`;
    if (a.type === 'bookmark') return `Someone saved ${name}`;
    if (a.type === 'review') return `${a.actor ?? 'A user'} left a ${a.rating ?? 5}★ review`;
    return a.type;
}

export default function SocialProof({ products, feature_catalog, defaults, realtime_available, billing_url }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [productId, setProductId] = useState(products[0]?.id ?? 0);
    const product = products.find((p) => p.id === productId) ?? products[0];
    const widget = product?.widget ?? null;
    const [settings, setSettings] = useState<Settings>(widget?.settings ?? defaults);
    const [tab, setTab] = useState<Tab>('Notifications');
    const [saving, setSaving] = useState(false);
    const [copied, setCopied] = useState(false);
    const preview = useRef<HTMLDivElement>(null);

    useEffect(() => setSettings(widget?.settings ?? defaults), [widget, defaults]);

    const allowed = (f: string) => product?.allowed_features.includes(f) ?? false;
    const set = <K extends keyof Settings>(k: K, v: Settings[K]) => setSettings((s) => ({ ...s, [k]: v }));
    const dirty = useMemo(() => JSON.stringify(settings) !== JSON.stringify(widget?.settings ?? defaults), [settings, widget, defaults]);
    const snippet = widget ? `<script async src="${widget.script_url}"></script>` : '';

    // Live preview runs the real embed (served from this site) against the SAVED settings.
    useEffect(() => {
        const box = preview.current;
        if (!box || !widget?.enabled) return;
        box.replaceChildren();
        const s = document.createElement('script');
        s.async = true;
        s.src = widget.preview_url;
        s.dataset.preview = '1';
        s.dataset.target = '#sp-preview';
        document.body.appendChild(s);
        return () => {
            s.remove();
            box.replaceChildren();
        };
    }, [widget?.preview_url, widget?.enabled]);

    const save = () => {
        if (!product) return;
        setSaving(true);
        router.put(`/owner/products/${product.id}/social-proof`, settings as unknown as Record<string, never>, { preserveScroll: true, onFinish: () => setSaving(false) });
    };

    const copy = async () => {
        await navigator.clipboard.writeText(snippet);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    const enabledCount = product ? product.allowed_features.length : 0;
    const maxDay = Math.max(1, ...(widget?.stats.days.map((d) => d.impressions) ?? [1]));

    return (
        <OwnerLayout>
            <Head title="Social proof" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Social proof</h1>
                    <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                        Show real upvotes, reviews, saves and live visitors as small popups on your own website. One line of code, updates live.
                    </p>
                </div>
                {products.length > 1 && (
                    <div className="w-64">
                        <Label htmlFor="sp-product">Product</Label>
                        <NativeSelect id="sp-product" value={String(product?.id)} onChange={(e) => setProductId(Number(e.target.value))}>
                            {products.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                )}
            </div>
            {(errors?.social_proof || Object.keys(errors ?? {}).length > 0) && (
                <p className="mb-4 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
                    {errors.social_proof ?? Object.values(errors)[0]}
                </p>
            )}

            {!product ? (
                <EmptyState
                    icon={<Megaphone className="h-6 w-6" aria-hidden="true" />}
                    title="No published products yet"
                    description="Social proof becomes available once one of your listings is published."
                />
            ) : !widget || !widget.enabled ? (
                <Card className="p-6">
                    <h2 className="text-lg font-semibold">Turn on social proof for {product.name}</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Your plan includes {enabledCount} of {Object.keys(feature_catalog).length} features.{' '}
                        <Link href={billing_url} className="font-medium text-primary hover:underline">
                            Compare plans
                        </Link>
                    </p>
                    <ul className="mt-4 grid gap-2 sm:grid-cols-2">
                        {Object.entries(feature_catalog).map(([key, f]) => (
                            <li key={key} className="flex items-start gap-2 text-sm">
                                {allowed(key) ? <Check className="mt-0.5 h-4 w-4 shrink-0 text-success" aria-hidden="true" /> : <Lock className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />}
                                <span>
                                    <span className="font-medium">{f.label}</span> <span className="text-muted-foreground">— {f.description}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                    <Button className="mt-6" onClick={() => router.post(`/owner/products/${product.id}/social-proof`, {}, { preserveScroll: true })}>
                        {widget ? 'Switch social proof back on' : 'Turn on social proof'}
                    </Button>
                </Card>
            ) : (
                <div className="grid gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
                    <Card className="p-0">
                        <div role="tablist" aria-label="Widget settings" className="flex gap-1 overflow-x-auto border-b border-border px-3 pt-3">
                            {TABS.map((t) => (
                                <button
                                    key={t}
                                    role="tab"
                                    type="button"
                                    aria-selected={tab === t}
                                    onClick={() => setTab(t)}
                                    className={`whitespace-nowrap rounded-t-md px-3 py-2 text-sm font-medium ${tab === t ? 'border-b-2 border-primary text-primary' : 'text-muted-foreground hover:text-foreground'}`}
                                >
                                    {t}
                                </button>
                            ))}
                        </div>
                        <div className="space-y-3 p-5" role="tabpanel">
                            {tab === 'Notifications' && (
                                <>
                                    {SOURCES.map((s) => (
                                        <Toggle
                                            key={s}
                                            label={feature_catalog[s].label}
                                            description={feature_catalog[s].description}
                                            checked={settings.sources[s]}
                                            disabled={!allowed(s)}
                                            onChange={(v) => set('sources', { ...settings.sources, [s]: v })}
                                            extra={!allowed(s) && <Locked billing={billing_url} />}
                                        />
                                    ))}
                                    <Toggle
                                        label={feature_catalog.realtime.label}
                                        description={realtime_available ? feature_catalog.realtime.description : 'Live push is not set up on this server yet; the widget refreshes every minute instead.'}
                                        checked={settings.realtime}
                                        disabled={!allowed('realtime')}
                                        onChange={(v) => set('realtime', v)}
                                        extra={!allowed('realtime') ? <Locked billing={billing_url} /> : realtime_available ? <Badge variant="success">Reverb</Badge> : null}
                                    />
                                    <div>
                                        <Label htmlFor="sp-lookback">Show activity from the last</Label>
                                        <NativeSelect id="sp-lookback" value={settings.lookback_days} onChange={(e) => set('lookback_days', Number(e.target.value))}>
                                            {[1, 3, 7, 14, 30].map((d) => (
                                                <option key={d} value={d}>
                                                    {d} day{d === 1 ? '' : 's'}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </div>
                                </>
                            )}

                            {tab === 'Design' && (
                                <>
                                    <div className="flex items-center justify-between">
                                        <span className="text-sm font-medium">{feature_catalog.position.label}</span>
                                        {!allowed('position') && <Locked billing={billing_url} />}
                                    </div>
                                    <div className="grid grid-cols-2 gap-2">
                                        {(['top-left', 'top-right', 'bottom-left', 'bottom-right'] as const).map((p) => (
                                            <button
                                                key={p}
                                                type="button"
                                                disabled={!allowed('position')}
                                                onClick={() => set('position', p)}
                                                aria-pressed={settings.position === p}
                                                className={`rounded-md border px-3 py-2 text-sm capitalize ${settings.position === p ? 'border-primary bg-primary-soft text-primary' : 'border-border'} disabled:opacity-50`}
                                            >
                                                {p.replace('-', ' ')}
                                            </button>
                                        ))}
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <Label htmlFor="sp-theme">Theme</Label>
                                            <NativeSelect id="sp-theme" value={settings.theme} disabled={!allowed('theme')} onChange={(e) => set('theme', e.target.value as Settings['theme'])}>
                                                <option value="light">Light</option>
                                                <option value="dark">Dark</option>
                                                <option value="auto">Match visitor (auto)</option>
                                            </NativeSelect>
                                        </div>
                                        <div>
                                            <Label htmlFor="sp-accent">Accent color</Label>
                                            <div className="flex gap-2">
                                                <input
                                                    id="sp-accent"
                                                    type="color"
                                                    value={settings.accent}
                                                    disabled={!allowed('theme')}
                                                    onChange={(e) => set('accent', e.target.value.toUpperCase())}
                                                    className="h-10 w-12 cursor-pointer rounded-md border border-border bg-surface p-1"
                                                />
                                                <Input value={settings.accent} disabled={!allowed('theme')} onChange={(e) => set('accent', e.target.value)} aria-label="Accent color hex" />
                                            </div>
                                        </div>
                                    </div>
                                    {!allowed('theme') && <Locked billing={billing_url} />}
                                    <p className="text-xs text-muted-foreground">
                                        {product.unbranded ? 'Your plan hides the “verified by” credit.' : 'Popups show a small “verified by” credit on your plan.'}
                                    </p>
                                </>
                            )}

                            {tab === 'Timing' && (
                                <>
                                    {!allowed('timing') && (
                                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                            Custom timing is a paid feature. <Locked billing={billing_url} />
                                        </p>
                                    )}
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {(
                                            [
                                                ['initial_delay', 'First popup after (seconds)', 0, 120],
                                                ['display', 'Show each popup for (seconds)', 2, 30],
                                                ['gap', 'Wait between popups (seconds)', 2, 300],
                                                ['max_per_visit', 'Max popups per visit', 1, 100],
                                            ] as const
                                        ).map(([k, label, min, max]) => (
                                            <div key={k}>
                                                <Label htmlFor={`sp-${k}`}>{label}</Label>
                                                <Input
                                                    id={`sp-${k}`}
                                                    type="number"
                                                    min={min}
                                                    max={max}
                                                    disabled={!allowed('timing')}
                                                    value={settings.timing[k]}
                                                    onChange={(e) => set('timing', { ...settings.timing, [k]: Number(e.target.value) })}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <Toggle label="Loop" description="Start again from the first popup after the last one." checked={settings.timing.loop} disabled={!allowed('timing')} onChange={(v) => set('timing', { ...settings.timing, loop: v })} />
                                    <Toggle
                                        label="Show on phones"
                                        description="Turn off to keep small screens clean."
                                        checked={settings.show_on_mobile}
                                        disabled={!allowed('mobile_and_dismiss')}
                                        onChange={(v) => set('show_on_mobile', v)}
                                        extra={!allowed('mobile_and_dismiss') && <Locked billing={billing_url} />}
                                    />
                                    <Toggle
                                        label="Visitors can close popups"
                                        description="A × button hides popups for the rest of the visit."
                                        checked={settings.allow_dismiss}
                                        disabled={!allowed('mobile_and_dismiss')}
                                        onChange={(v) => set('allow_dismiss', v)}
                                    />
                                </>
                            )}

                            {tab === 'Targeting' && (
                                <>
                                    <div>
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="sp-include">Only show on these pages (one per line)</Label>
                                            {!allowed('page_targeting') && <Locked billing={billing_url} />}
                                        </div>
                                        <Textarea
                                            id="sp-include"
                                            rows={3}
                                            placeholder={'/\n/pricing\n/blog/*'}
                                            disabled={!allowed('page_targeting')}
                                            value={settings.include_paths.join('\n')}
                                            onChange={(e) => set('include_paths', e.target.value.split('\n'))}
                                            onBlur={(e) => set('include_paths', lines(e.target.value))}
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">Empty = every page. Use * as a wildcard.</p>
                                    </div>
                                    <div>
                                        <Label htmlFor="sp-exclude">Never show on (one per line)</Label>
                                        <Textarea
                                            id="sp-exclude"
                                            rows={3}
                                            placeholder={'/checkout*\n/app/*'}
                                            disabled={!allowed('page_targeting')}
                                            value={settings.exclude_paths.join('\n')}
                                            onChange={(e) => set('exclude_paths', e.target.value.split('\n'))}
                                            onBlur={(e) => set('exclude_paths', lines(e.target.value))}
                                        />
                                    </div>
                                    <div>
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="sp-domains">Only run on these domains (one per line)</Label>
                                            {!allowed('domain_allowlist') && <Locked billing={billing_url} />}
                                        </div>
                                        <Textarea
                                            id="sp-domains"
                                            rows={2}
                                            placeholder="example.com"
                                            disabled={!allowed('domain_allowlist')}
                                            value={settings.allowed_domains.join('\n')}
                                            onChange={(e) => set('allowed_domains', e.target.value.split('\n'))}
                                            onBlur={(e) => set('allowed_domains', lines(e.target.value))}
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">Subdomains are included. Stops others copying your widget onto their site.</p>
                                    </div>
                                </>
                            )}

                            {tab === 'Messages' && (
                                <>
                                    {product.messages_max === 0 ? (
                                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                            Custom announcements are a paid feature. <Locked billing={billing_url} />
                                        </p>
                                    ) : (
                                        <>
                                            <p className="text-sm text-muted-foreground">
                                                Your own popups between the activity, e.g. “Launch week: 30% off with code HUNT30”. {settings.messages.length}/{product.messages_max} used.
                                            </p>
                                            {settings.messages.map((m, i) => (
                                                <div key={i} className="space-y-2 rounded-md border border-border p-3">
                                                    <div className="flex items-center gap-2">
                                                        <Input
                                                            aria-label={`Message ${i + 1} text`}
                                                            maxLength={140}
                                                            placeholder="Message (up to 140 characters)"
                                                            value={m.text}
                                                            onChange={(e) => set('messages', settings.messages.map((x, j) => (j === i ? { ...x, text: e.target.value } : x)))}
                                                        />
                                                        <Button type="button" variant="ghost" size="icon" aria-label={`Remove message ${i + 1}`} onClick={() => set('messages', settings.messages.filter((_, j) => j !== i))}>
                                                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                                                        </Button>
                                                    </div>
                                                    <Input
                                                        aria-label={`Message ${i + 1} link`}
                                                        type="url"
                                                        placeholder="https://… (optional link)"
                                                        value={m.url ?? ''}
                                                        onChange={(e) => set('messages', settings.messages.map((x, j) => (j === i ? { ...x, url: e.target.value || null } : x)))}
                                                    />
                                                </div>
                                            ))}
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                disabled={settings.messages.length >= product.messages_max}
                                                onClick={() => set('messages', [...settings.messages, { text: '', url: null }])}
                                            >
                                                <Plus className="mr-1 h-4 w-4" aria-hidden="true" />
                                                Add message
                                            </Button>
                                        </>
                                    )}
                                </>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border px-5 py-3">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    if (window.confirm('Pause social proof? The embed stays on your site but shows nothing.')) {
                                        router.delete(`/owner/products/${product.id}/social-proof`, { preserveScroll: true });
                                    }
                                }}
                            >
                                Pause widget
                            </Button>
                            <div className="flex items-center gap-2">
                                {dirty && <span className="text-xs text-muted-foreground">Unsaved changes</span>}
                                <Button onClick={save} disabled={saving || !dirty}>
                                    {saving ? 'Saving…' : 'Save settings'}
                                </Button>
                            </div>
                        </div>
                    </Card>

                    <div className="space-y-6">
                        <Card className="p-5">
                            <div className="mb-2 flex items-center justify-between">
                                <h2 className="text-sm font-semibold">Embed code</h2>
                                <Button type="button" size="sm" variant="secondary" onClick={copy}>
                                    {copied ? <Check className="mr-1 h-3.5 w-3.5" aria-hidden="true" /> : <Copy className="mr-1 h-3.5 w-3.5" aria-hidden="true" />}
                                    {copied ? 'Copied' : 'Copy'}
                                </Button>
                            </div>
                            <pre className="overflow-x-auto whitespace-pre-wrap break-all rounded-md border border-border bg-muted p-3 text-xs">
                                <code>{snippet}</code>
                            </pre>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Paste it once before <code>&lt;/body&gt;</code> (Webflow: Site settings → Custom code; WordPress: footer scripts; Framer: Site settings → End of body). Settings
                                changes apply without touching the code.
                            </p>
                        </Card>

                        <Card className="p-5">
                            <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                                Live preview
                                {settings.realtime && allowed('realtime') && realtime_available && (
                                    <Badge variant="success">
                                        <Radio className="mr-1 h-3 w-3" aria-hidden="true" />
                                        live
                                    </Badge>
                                )}
                            </h2>
                            <div
                                id="sp-preview"
                                ref={preview}
                                className={`relative h-64 overflow-hidden rounded-md border border-dashed ${widget.settings.theme === 'dark' ? 'bg-zinc-900' : 'bg-muted/40'}`}
                            />
                            <p className="mt-2 text-xs text-muted-foreground">Uses your saved settings{dirty ? ' (save to update)' : ''}. Preview cycles quickly and isn&apos;t counted.</p>
                        </Card>

                        {allowed('analytics') ? (
                            <Card className="p-5">
                                <h2 className="mb-3 text-sm font-semibold">Last 30 days</h2>
                                <dl className="grid grid-cols-4 gap-2 text-sm">
                                    {(
                                        [
                                            ['Page views', widget.stats.totals.views],
                                            ['Popups shown', widget.stats.totals.impressions],
                                            ['Clicks', widget.stats.totals.clicks],
                                            ['Click rate', widget.stats.totals.ctr === null ? '—' : `${widget.stats.totals.ctr}%`],
                                        ] as const
                                    ).map(([label, v]) => (
                                        <div key={label}>
                                            <dt className="text-xs text-muted-foreground">{label}</dt>
                                            <dd className="text-lg font-semibold">{typeof v === 'number' ? v.toLocaleString() : v}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <div className="mt-4 flex h-16 items-end gap-[3px]" role="img" aria-label="Popups shown per day, last 30 days">
                                    {widget.stats.days.map((d) => (
                                        <span
                                            key={d.day}
                                            title={`${d.day}: ${d.impressions} shown, ${d.clicks} clicks`}
                                            className="flex-1 rounded-sm bg-primary/70"
                                            style={{ height: `${Math.max(4, (d.impressions / maxDay) * 100)}%`, opacity: d.impressions ? 1 : 0.25 }}
                                        />
                                    ))}
                                </div>
                            </Card>
                        ) : (
                            <Card className="flex items-center justify-between p-5 text-sm">
                                <span className="text-muted-foreground">Impressions, clicks and click rate per day.</span>
                                <Locked billing={billing_url} />
                            </Card>
                        )}

                        <Card className="p-5">
                            <h2 className="mb-3 text-sm font-semibold">Recent activity</h2>
                            {widget.recent.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Nothing yet. New upvotes, saves and 4–5★ reviews of {product.name} show up here and on your site.</p>
                            ) : (
                                <ul className="space-y-2 text-sm">
                                    {widget.recent.map((a) => (
                                        <li key={a.id} className="flex justify-between gap-3">
                                            <span>{activityLabel(a, product.name)}</span>
                                            <span className="shrink-0 text-xs text-muted-foreground">{new Date(a.at).toLocaleString()}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>
                </div>
            )}
        </OwnerLayout>
    );
}
