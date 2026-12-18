import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { FOUNDER_BADGES } from '@/lib/founderBadges';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface OwnedProduct {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
}

interface Props {
    products: OwnedProduct[];
    categories?: { id: number; name: string }[];
    pricing_models?: string[];
    today: string;
    timezone: string;
    require_approval: boolean;
    limits: { tagline_max: number; description_max: number };
}

const TECH_STACK_PRESETS = [
    'Laravel',
    'PHP',
    'JavaScript',
    'TypeScript',
    'React',
    'Vue',
    'Next.js',
    'Node.js',
    'Python',
    'FastAPI',
    'Django',
    'Go',
    'Rust',
    'Tailwind CSS',
    'PostgreSQL',
    'Supabase',
    'Firebase',
    'OpenAI',
    'Docker',
    'AWS',
];

const INDIE_TAG_PRESETS = [
    'Solo-Founded',
    'Bootstrapped',
    'Open Revenue',
    'Open-Source',
    'Profitable',
    'No-Code',
];

const ALTERNATIVE_TOOL_PRESETS = [
    'Notion',
    'Intercom',
    'Mailchimp',
    'HubSpot',
    'Slack',
    'Airtable',
    'Zapier',
    'Calendly',
    'Linear',
    'Jira',
    'Salesforce',
    'Zendesk',
];

const PRICING_LABELS: Record<string, string> = {
    free: 'Free',
    freemium: 'Freemium',
    paid: 'Paid',
    lifetime_deal: 'Lifetime Deal',
    contact: 'Contact for pricing',
    unknown: 'Not specified',
};

export default function Create({
    products,
    categories = [],
    pricing_models = ['free', 'freemium', 'paid', 'lifetime_deal', 'contact'],
    today,
    timezone,
    require_approval,
    limits,
}: Props) {
    const first = products[0];
    const [customTech, setCustomTech] = useState('');
    const [customAlt, setCustomAlt] = useState('');

    const form = useForm({
        mode: products.length > 0 ? ('existing' as 'existing' | 'new') : ('new' as 'existing' | 'new'),
        product_id: first ? String(first.id) : '',
        product_name: '',
        website_url: '',
        launch_date: today,
        launch_time: '00:00',
        tagline: first?.tagline ?? '',
        description: '',
        pricing_model: 'freemium',
        starting_price: '',
        affiliate_commission: '',
        promo_code: '',
        promo_description: '',
        categories: [] as number[],
        founders: '',
        tech_stack: [] as string[],
        indie_tags: [] as string[],
        alternatives_to: [] as string[],
        is_unique: false,
        status_badges: [] as string[],
        logo_file: null as File | null,
        screenshot_file: null as File | null,
        save_as_draft: false,
    });

    const addDays = (baseIso: string, days: number): string => {
        const d = new Date(`${baseIso}T00:00:00Z`);
        d.setUTCDate(d.getUTCDate() + days);
        return d.toISOString().slice(0, 10);
    };

    const nextMonday = (baseIso: string): string => {
        const d = new Date(`${baseIso}T00:00:00Z`);
        const delta = (8 - d.getUTCDay()) % 7 || 7;
        d.setUTCDate(d.getUTCDate() + delta);
        return d.toISOString().slice(0, 10);
    };

    const presets = [
        { label: 'Today (Go live now)', date: today },
        { label: 'Tomorrow', date: addDays(today, 1) },
        { label: 'In 3 days', date: addDays(today, 3) },
        { label: 'Next Monday', date: nextMonday(today) },
    ];

    const onProductChange = (id: string) => {
        const picked = products.find((p) => String(p.id) === id);
        form.setData((prev) => ({
            ...prev,
            product_id: id,
            tagline: picked?.tagline ?? '',
        }));
    };

    const toggleItem = (field: 'tech_stack' | 'indie_tags' | 'alternatives_to' | 'status_badges', item: string, max: number) => {
        const current = form.data[field];
        if (current.includes(item)) {
            form.setData(field, current.filter((x) => x !== item));
        } else if (current.length < max) {
            form.setData(field, [...current, item]);
        }
    };

    const toggleCategory = (id: number) => {
        const cur = form.data.categories;
        if (cur.includes(id)) {
            form.setData('categories', cur.filter((x) => x !== id));
        } else if (cur.length < 4) {
            form.setData('categories', [...cur, id]);
        }
    };

    const addCustomTech = () => {
        const clean = customTech.trim();
        if (!clean || form.data.tech_stack.length >= 20) return;
        if (!form.data.tech_stack.some((x) => x.toLowerCase() === clean.toLowerCase())) {
            form.setData('tech_stack', [...form.data.tech_stack, clean]);
        }
        setCustomTech('');
    };

    const addCustomAlt = () => {
        const clean = customAlt.trim();
        if (!clean || form.data.alternatives_to.length >= 3) return;
        if (!form.data.alternatives_to.some((x) => x.toLowerCase() === clean.toLowerCase())) {
            form.setData('alternatives_to', [...form.data.alternatives_to, clean]);
        }
        setCustomAlt('');
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/owner/launches', { forceFormData: form.data.mode === 'new' });
    };

    return (
        <DashboardLayout>
            <Head title="Schedule a Launch" />
            <div className="mb-6 flex items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Schedule a launch</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Launches go live automatically on your chosen date &amp; time ({timezone}).
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <Link href="/owner/launches">Back</Link>
                </Button>
            </div>

            <Card className="max-w-3xl p-6">
                <div className="mb-5 flex flex-wrap gap-2 border-b border-border pb-4">
                    {products.length > 0 && (
                        <button
                            type="button"
                            onClick={() => {
                                const picked = products.find((p) => String(p.id) === form.data.product_id) ?? products[0];
                                form.setData((prev) => ({
                                    ...prev,
                                    mode: 'existing',
                                    product_id: picked ? String(picked.id) : prev.product_id,
                                    tagline: picked?.tagline ?? prev.tagline,
                                }));
                            }}
                            className={`rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${
                                form.data.mode === 'existing'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'border border-border bg-surface text-foreground hover:bg-muted'
                            }`}
                        >
                            From my submitted products ({products.length})
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() =>
                            form.setData((prev) => ({
                                ...prev,
                                mode: 'new',
                                tagline: prev.mode === 'existing' ? '' : prev.tagline,
                            }))
                        }
                        className={`rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${
                            form.data.mode === 'new'
                                ? 'bg-primary text-primary-foreground'
                                : 'border border-border bg-surface text-foreground hover:bg-muted'
                        }`}
                    >
                        Launch a new product directly
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-5">
                    {form.data.mode === 'existing' && products.length > 0 ? (
                        <div>
                            <Label htmlFor="product_id">Product</Label>
                            <NativeSelect
                                id="product_id"
                                value={form.data.product_id}
                                onChange={(e) => onProductChange(e.target.value)}
                                aria-invalid={!!form.errors.product_id}
                            >
                                {products.map((p) => (
                                    <option key={p.id} value={String(p.id)}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError message={form.errors.product_id} />
                        </div>
                    ) : (
                        <div className="space-y-5">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="product_name">Product name</Label>
                                    <Input
                                        id="product_name"
                                        value={form.data.product_name}
                                        onChange={(e) => form.setData('product_name', e.target.value)}
                                        placeholder="e.g. Acme AI"
                                        required
                                        aria-invalid={!!form.errors.product_name}
                                    />
                                    <FieldError message={form.errors.product_name} />
                                </div>
                                <div>
                                    <Label htmlFor="website_url">Website URL</Label>
                                    <Input
                                        id="website_url"
                                        type="url"
                                        value={form.data.website_url}
                                        onChange={(e) => form.setData('website_url', e.target.value)}
                                        placeholder="https://example.com"
                                        required
                                        aria-invalid={!!form.errors.website_url}
                                    />
                                    <FieldError message={form.errors.website_url} />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="logo_file">Logo (PNG, JPG, WebP, SVG — optional)</Label>
                                    <Input
                                        id="logo_file"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                        onChange={(e) => form.setData('logo_file', e.target.files?.[0] ?? null)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="screenshot_file">Screenshot (PNG, JPG, WebP, SVG — optional)</Label>
                                    <Input
                                        id="screenshot_file"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                        onChange={(e) => form.setData('screenshot_file', e.target.files?.[0] ?? null)}
                                    />
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="space-y-3 rounded-lg border border-border bg-muted/30 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Label htmlFor="launch_date" className="mb-0">
                                Launch date &amp; time ({timezone})
                            </Label>
                            <span className="text-xs font-medium text-primary">Auto-launches automatically</span>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {presets.map((p) => (
                                <button
                                    key={p.label}
                                    type="button"
                                    onClick={() => form.setData('launch_date', p.date)}
                                    className={`rounded-md border px-2.5 py-1 text-xs font-medium transition-colors ${
                                        form.data.launch_date === p.date
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-surface text-foreground hover:bg-muted'
                                    }`}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="launch_date" className="text-xs text-muted-foreground">
                                    Date
                                </Label>
                                <Input
                                    id="launch_date"
                                    type="date"
                                    min={today}
                                    value={form.data.launch_date}
                                    onChange={(e) => form.setData('launch_date', e.target.value)}
                                    required
                                    aria-invalid={!!form.errors.launch_date}
                                />
                                <FieldError message={form.errors.launch_date} />
                            </div>
                            <div>
                                <Label htmlFor="launch_time" className="text-xs text-muted-foreground">
                                    Start time ({timezone})
                                </Label>
                                <Input
                                    id="launch_time"
                                    type="time"
                                    value={form.data.launch_time}
                                    onChange={(e) => form.setData('launch_time', e.target.value)}
                                    aria-invalid={!!form.errors.launch_time}
                                />
                                <FieldError message={form.errors.launch_time} />
                            </div>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {form.data.launch_date === today
                                ? 'Selecting today will activate your launch automatically as soon as it is scheduled/approved.'
                                : `Your product will automatically go live on ${form.data.launch_date} at ${form.data.launch_time || '00:00'} (${timezone}) and run for 24 hours.`}
                        </p>
                    </div>

                    <div>
                        <Label htmlFor="tagline">Launch tagline</Label>
                        <Input
                            id="tagline"
                            value={form.data.tagline}
                            onChange={(e) => form.setData('tagline', e.target.value)}
                            maxLength={limits.tagline_max}
                            placeholder="One clear sentence describing what your product does"
                            required
                            aria-invalid={!!form.errors.tagline}
                        />
                        <FieldError message={form.errors.tagline} />
                    </div>

                    <div>
                        <Label htmlFor="description">Description / Launch notes</Label>
                        <Textarea
                            id="description"
                            rows={4}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            maxLength={limits.description_max}
                            placeholder="Tell makers and buyers what problem you solve, key features, and why you built it..."
                            aria-invalid={!!form.errors.description}
                        />
                        <FieldError message={form.errors.description} />
                    </div>

                    {form.data.mode === 'new' && (
                        <div className="space-y-5 border-t border-border pt-5">
                            <h2 className="text-sm font-semibold text-foreground">Product Details, Pricing &amp; SEO</h2>

                            {/* Pricing & Affiliate */}
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <Label htmlFor="pricing_model">Pricing model</Label>
                                    <NativeSelect
                                        id="pricing_model"
                                        value={form.data.pricing_model}
                                        onChange={(e) => form.setData('pricing_model', e.target.value)}
                                    >
                                        {pricing_models.map((pm) => (
                                            <option key={pm} value={pm}>
                                                {PRICING_LABELS[pm] ?? pm}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                                <div>
                                    <Label htmlFor="starting_price">Starting price (optional)</Label>
                                    <Input
                                        id="starting_price"
                                        value={form.data.starting_price}
                                        onChange={(e) => form.setData('starting_price', e.target.value)}
                                        placeholder="e.g. $9/mo or $49 LTD"
                                        maxLength={40}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="affiliate_commission">Affiliate commission</Label>
                                    <Input
                                        id="affiliate_commission"
                                        value={form.data.affiliate_commission}
                                        onChange={(e) => form.setData('affiliate_commission', e.target.value)}
                                        placeholder="e.g. 30% recurring"
                                        maxLength={60}
                                    />
                                </div>
                            </div>

                            {/* Categories */}
                            {categories.length > 0 && (
                                <div>
                                    <Label>Categories (pick up to 4)</Label>
                                    <div className="mt-1.5 flex flex-wrap gap-1.5">
                                        {categories.map((c) => {
                                            const active = form.data.categories.includes(c.id);
                                            return (
                                                <button
                                                    key={c.id}
                                                    type="button"
                                                    disabled={!active && form.data.categories.length >= 4}
                                                    onClick={() => toggleCategory(c.id)}
                                                    className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors disabled:opacity-40 ${
                                                        active
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-border bg-surface text-foreground hover:bg-muted'
                                                    }`}
                                                >
                                                    {active ? `✓ ${c.name}` : c.name}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {/* Founders */}
                            <div>
                                <Label htmlFor="founders">Founders (comma-separated)</Label>
                                <Input
                                    id="founders"
                                    value={form.data.founders}
                                    onChange={(e) => form.setData('founders', e.target.value)}
                                    placeholder="e.g. Jane Doe, John Smith"
                                />
                            </div>

                            {/* Alternative To */}
                            <div>
                                <Label>
                                    Alternative to <span className="text-destructive">*</span> (pick 1–3 established tools)
                                </Label>
                                <label className="mt-1.5 flex items-start gap-2 text-sm text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 rounded border-border"
                                        checked={form.data.is_unique}
                                        onChange={(e) => form.setData('is_unique', e.target.checked)}
                                    />
                                    <span>
                                        <span className="font-medium text-foreground">This product is unique</span>: there is no established tool it
                                        replaces.
                                    </span>
                                </label>
                                {form.errors.alternatives_to && <p className="mt-1 text-sm text-destructive">{form.errors.alternatives_to}</p>}
                                {!form.data.is_unique && (<>
                                <div className="mt-1.5 flex flex-wrap gap-1.5">
                                    {ALTERNATIVE_TOOL_PRESETS.map((tool) => {
                                        const active = form.data.alternatives_to.includes(tool);
                                        return (
                                            <button
                                                key={tool}
                                                type="button"
                                                disabled={!active && form.data.alternatives_to.length >= 3}
                                                onClick={() => toggleItem('alternatives_to', tool, 3)}
                                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors disabled:opacity-40 ${
                                                    active
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-surface text-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {active ? `✓ ${tool}` : tool}
                                            </button>
                                        );
                                    })}
                                    {form.data.alternatives_to
                                        .filter((t) => !ALTERNATIVE_TOOL_PRESETS.includes(t))
                                        .map((tool) => (
                                            <button
                                                key={tool}
                                                type="button"
                                                onClick={() => toggleItem('alternatives_to', tool, 3)}
                                                className="rounded-full border border-primary bg-primary px-3 py-1 text-xs font-medium text-primary-foreground"
                                            >
                                                ✓ {tool} ×
                                            </button>
                                        ))}
                                </div>
                                <div className="mt-2 flex items-center gap-2">
                                    <Input
                                        value={customAlt}
                                        onChange={(e) => setCustomAlt(e.target.value)}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                addCustomAlt();
                                            }
                                        }}
                                        placeholder="Add another tool (e.g. Typeform, Loom)..."
                                        className="max-w-xs"
                                    />
                                    <Button type="button" variant="secondary" size="sm" disabled={form.data.alternatives_to.length >= 3} onClick={addCustomAlt}>
                                        <Plus className="mr-1 h-3.5 w-3.5" />
                                        Add
                                    </Button>
                                </div>
                                </>)}
                            </div>

                            {/* Built with / Tech stack */}
                            <div>
                                <Label>Built with / Tech stack (select or add your own)</Label>
                                <div className="mt-1.5 flex flex-wrap gap-1.5">
                                    {TECH_STACK_PRESETS.map((tech) => {
                                        const active = form.data.tech_stack.includes(tech);
                                        return (
                                            <button
                                                key={tech}
                                                type="button"
                                                onClick={() => toggleItem('tech_stack', tech, 20)}
                                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                    active
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-surface text-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {active ? `✓ ${tech}` : tech}
                                            </button>
                                        );
                                    })}
                                    {form.data.tech_stack
                                        .filter((t) => !TECH_STACK_PRESETS.includes(t))
                                        .map((tech) => (
                                            <button
                                                key={tech}
                                                type="button"
                                                onClick={() => toggleItem('tech_stack', tech, 20)}
                                                className="rounded-full border border-primary bg-primary px-3 py-1 text-xs font-medium text-primary-foreground"
                                            >
                                                ✓ {tech} ×
                                            </button>
                                        ))}
                                </div>
                                <div className="mt-2 flex items-center gap-2">
                                    <Input
                                        value={customTech}
                                        onChange={(e) => setCustomTech(e.target.value)}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                addCustomTech();
                                            }
                                        }}
                                        placeholder="Add custom tech (e.g. Inertia, Svelte, Claude)..."
                                        className="max-w-xs"
                                    />
                                    <Button type="button" variant="secondary" size="sm" onClick={addCustomTech}>
                                        <Plus className="mr-1 h-3.5 w-3.5" />
                                        Add
                                    </Button>
                                </div>
                            </div>

                            {/* Indie Milestones */}
                            <div>
                                <Label>Indie milestones (optional)</Label>
                                <div className="mt-1.5 flex flex-wrap gap-1.5">
                                    {INDIE_TAG_PRESETS.map((tag) => {
                                        const active = form.data.indie_tags.includes(tag);
                                        return (
                                            <button
                                                key={tag}
                                                type="button"
                                                onClick={() => toggleItem('indie_tags', tag, 10)}
                                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                    active
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-surface text-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {active ? `✓ ${tag}` : tag}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Founder Status Badges */}
                            <div>
                                <Label>Founder feedback &amp; status badges (optional)</Label>
                                <div className="mt-1.5 flex flex-wrap gap-1.5">
                                    {FOUNDER_BADGES.map((b) => {
                                        const active = form.data.status_badges.includes(b.key);
                                        return (
                                            <button
                                                key={b.key}
                                                type="button"
                                                onClick={() => toggleItem('status_badges', b.key, 4)}
                                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                    active
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-border bg-surface text-foreground hover:bg-muted'
                                                }`}
                                            >
                                                {active ? `✓ ${b.label}` : b.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Deals & Perks */}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="promo_code">Deal promo code (optional — lists on /deals)</Label>
                                    <Input
                                        id="promo_code"
                                        value={form.data.promo_code}
                                        onChange={(e) => form.setData('promo_code', e.target.value)}
                                        placeholder="e.g. LAUNCH30"
                                        maxLength={60}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="promo_description">Deal / perk description (optional)</Label>
                                    <Input
                                        id="promo_description"
                                        value={form.data.promo_description}
                                        onChange={(e) => form.setData('promo_description', e.target.value)}
                                        placeholder="e.g. 30% off for 6 months"
                                        maxLength={240}
                                    />
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="flex items-start gap-3 pt-2">
                        <input
                            id="save_as_draft"
                            type="checkbox"
                            className="mt-1 h-4 w-4 rounded border-border"
                            checked={form.data.save_as_draft}
                            onChange={(e) => form.setData('save_as_draft', e.target.checked)}
                        />
                        <div>
                            <Label htmlFor="save_as_draft" className="mb-0">
                                Save as draft
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                Keep this launch private until you are ready to schedule it.
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-3 pt-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.data.save_as_draft
                                ? 'Save draft'
                                : require_approval
                                  ? 'Submit launch for approval'
                                  : 'Schedule launch'}
                        </Button>
                    </div>
                </form>
            </Card>
        </DashboardLayout>
    );
}
