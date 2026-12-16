import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface OwnedProduct {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
}

interface Props {
    products: OwnedProduct[];
    today: string;
    timezone: string;
    require_approval: boolean;
    limits: { tagline_max: number; description_max: number };
}

export default function Create({ products, today, timezone, require_approval, limits }: Props) {
    const first = products[0];
    const form = useForm({
        mode: products.length > 0 ? ('existing' as 'existing' | 'new') : ('new' as 'existing' | 'new'),
        product_id: first ? String(first.id) : '',
        product_name: '',
        website_url: '',
        launch_date: today,
        launch_time: '00:00',
        tagline: first?.tagline ?? '',
        description: '',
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

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/owner/launches');
    };

    return (
        <DashboardLayout>
            <Head title="Schedule a Launch" />
            <div className="mb-6 flex items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Schedule a launch</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Launches go live at 00:00 {timezone} on your chosen launch date.
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <Link href="/owner/launches">Back</Link>
                </Button>
            </div>

            <Card className="max-w-2xl p-6">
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
                        onClick={() => form.setData('mode', 'new')}
                        className={`rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${
                            form.data.mode === 'new'
                                ? 'bg-primary text-primary-foreground'
                                : 'border border-border bg-surface text-foreground hover:bg-muted'
                        }`}
                    >
                        Launch a new product directly
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-4">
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
                                required
                                aria-invalid={!!form.errors.tagline}
                            />
                            <FieldError message={form.errors.tagline} />
                        </div>

                        <div>
                            <Label htmlFor="description">Launch notes (optional)</Label>
                            <Textarea
                                id="description"
                                rows={5}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                maxLength={limits.description_max}
                                aria-invalid={!!form.errors.description}
                            />
                            <FieldError message={form.errors.description} />
                        </div>

                        <div className="flex items-start gap-3">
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
