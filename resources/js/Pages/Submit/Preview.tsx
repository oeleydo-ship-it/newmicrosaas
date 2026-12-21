import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Provenance, SourceBadge } from '@/Components/domain/SourceBadge';
import { Button } from '@/Components/ui/Button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { FOUNDER_BADGES } from '@/lib/founderBadges';
import { LISTING_LIMITS as L } from '@/lib/listingLimits';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { ImagePlus, Loader2, Plus, Trash2 } from 'lucide-react';
import { useId, useMemo, useRef, useState } from 'react';
import { Controller, FieldPath, useFieldArray, useForm } from 'react-hook-form';
import { DEAL_MAX, makePreviewSchema, PreviewFormValues, toPayload } from './previewSchema';

interface Draft {
    name: string;
    tagline: string;
    description: string;
    categories: number[];
    tags: string[];
    features: string[];
    pricing_model: string;
    starting_price?: string;
    affiliate_commission?: string;
    promo_code?: string;
    promo_description?: string;
    founders?: string[];
    tech_stack?: string[];
    indie_tags?: string[];
    alternatives_to?: string[];
    is_unique?: boolean;
    status_badges?: string[];
    links: { label: string; url: string }[];
}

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
    'Ruby on Rails',
    'Tailwind CSS',
    'PostgreSQL',
    'MySQL',
    'Supabase',
    'Firebase',
    'OpenAI',
    'Docker',
    'AWS',
    'Cloudflare',
    'Flutter',
    'Swift',
];

interface Props {
    submission: { id: number; domain: string; website_url: string; recommend_deal?: boolean };
    draft: Draft;
    provenance: Record<string, Provenance>;
    unmatched_categories: string[];
    assets: {
        logo_url: string | null;
        screenshot_url: string | null;
        gallery?: { index: number; url: string }[];
    };
    options: { categories: { id: number; name: string }[]; pricing: string[] };
    uploads: { logo_max_bytes: number; screenshot_max_bytes: number; mimes: string[] };
    urls: { submit: string; logo: string; screenshot: string; gallery?: string; progress: string };
    duplicate?: { message: string } | null;
}

type Uploads = Props['uploads']; // limits and types come from the server config (config/submission.php), never hard-coded here

function ExtraScreenshotsUpload({
    submissionId,
    uploadUrl,
    initial,
}: {
    submissionId: number;
    uploadUrl: string;
    initial: { index: number; url: string }[];
}) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [items, setItems] = useState<{ index: number; url: string }[]>(initial);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const onPick = async (files: FileList | null) => {
        if (!files || files.length === 0) return;
        setError(undefined);
        setBusy(true);
        try {
            for (const file of Array.from(files)) {
                const fd = new FormData();
                fd.append('file', file);
                const res = await axios.post<{ gallery?: { index: number; url: string }[] }>(uploadUrl, fd, {
                    headers: { Accept: 'application/json' },
                });
                if (res.data?.gallery) {
                    setItems(res.data.gallery);
                }
            }
        } catch (err: unknown) {
            const msg =
                axios.isAxiosError(err) && err.response?.data?.errors?.file?.[0]
                    ? String(err.response.data.errors.file[0])
                    : 'Could not upload screenshot. Try PNG, JPEG, WebP, or SVG.';
            setError(msg);
        } finally {
            setBusy(false);
            if (inputRef.current) inputRef.current.value = '';
        }
    };

    const removeItem = async (idx: number) => {
        setError(undefined);
        try {
            const res = await axios.delete<{ gallery?: { index: number; url: string }[] }>(
                `/submissions/${submissionId}/assets/gallery/${idx}`,
                { headers: { Accept: 'application/json' } },
            );
            if (res.data?.gallery) {
                setItems(res.data.gallery);
            }
        } catch {
            setError('Could not remove screenshot.');
        }
    };

    return (
        <div className="border-t border-border pt-4">
            <div className="mb-2 flex items-center justify-between gap-2">
                <p className="text-xs font-medium text-foreground">Additional screenshots ({items.length} / 7)</p>
                <input
                    ref={inputRef}
                    type="file"
                    multiple
                    accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                    className="sr-only"
                    onChange={(e) => onPick(e.target.files)}
                />
                <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    disabled={busy || items.length >= 7}
                    onClick={() => inputRef.current?.click()}
                >
                    {busy ? 'Uploading...' : '+ Add screenshots'}
                </Button>
            </div>
            {items.length > 0 && (
                <div className="grid grid-cols-2 gap-2">
                    {items.map((item) => (
                        <div key={item.url} className="relative overflow-hidden rounded-md border border-border bg-muted">
                            <img src={item.url} alt={`Additional screenshot ${item.index + 1}`} className="aspect-[16/10] w-full object-cover" />
                            <button
                                type="button"
                                aria-label="Remove screenshot"
                                onClick={() => removeItem(item.index)}
                                className="absolute right-1 top-1 rounded-full bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold text-white hover:bg-destructive"
                            >
                                ×
                            </button>
                        </div>
                    ))}
                </div>
            )}
            {error && <p className="mt-1 text-xs text-destructive">{error}</p>}
        </div>
    );
}

/** "Replace" control for the logo / screenshot: client checks are UX only, the server re-validates and re-encodes. */
function ImageUpload({ kind, label, url, src, alt, source, errors, onAttempt, uploads }: {
    uploads: Uploads;
    kind: 'logo' | 'screenshot';
    label: string;
    url: string;
    src: string | null;
    alt: string;
    source?: Provenance;
    errors?: string;
    onAttempt: () => void;
}) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [local, setLocal] = useState<string | undefined>();
    const [previewSrc, setPreviewSrc] = useState<string | null>(src);
    const [badgeSource, setBadgeSource] = useState<Provenance | undefined>(source);

    const pick = async (file: File | undefined) => {
        setLocal(undefined);
        onAttempt();
        if (!file) return;
        const limit = kind === 'logo' ? uploads.logo_max_bytes : uploads.screenshot_max_bytes;
        const isSvgExt = file.name.toLowerCase().endsWith('.svg');
        if (!uploads.mimes.includes(file.type) && !isSvgExt) return setLocal('Upload a PNG, JPEG, WebP, GIF or SVG image.');
        if (file.size > limit) return setLocal(`That image is too large (max ${Math.round(limit / 1024 / 1024)} MB).`);

        setBusy(true);
        try {
            const formData = new FormData();
            formData.append('file', file);
            const res = await axios.post<{ url?: string | null }>(url, formData, {
                headers: { Accept: 'application/json' },
            });
            if (res.data?.url) {
                setPreviewSrc(res.data.url);
                setBadgeSource({ source: 'upload', label: 'Uploaded by you', confidence: null });
            }
        } catch (err: unknown) {
            const message =
                axios.isAxiosError(err) && err.response?.data?.errors?.file?.[0]
                    ? String(err.response.data.errors.file[0])
                    : axios.isAxiosError(err) && err.response?.data?.message
                      ? String(err.response.data.message)
                      : 'Upload failed. Please try another image.';
            setLocal(message);
        } finally {
            setBusy(false);
            if (input.current) input.current.value = '';
        }
    };

    return (
        <div>
            <div className="mb-1.5 flex flex-wrap items-center gap-2">
                <span className="text-sm font-medium">{label}</span>
                <SourceBadge info={badgeSource} />
            </div>
            <div className={kind === 'logo' ? 'relative flex h-24 w-24 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted' : 'relative overflow-hidden rounded-lg border border-border bg-muted'}>
                {busy ? (
                    <div className="flex min-h-[5.5rem] w-full flex-col items-center justify-center gap-1.5 p-3 text-xs font-medium text-muted-foreground">
                        <Loader2 className="h-4 w-4 animate-spin text-primary" aria-hidden="true" />
                        <span>Uploading image...</span>
                    </div>
                ) : previewSrc ? (
                    <img src={previewSrc} alt={alt} className={kind === 'logo' ? 'h-full w-full object-contain' : 'w-full object-cover'} />
                ) : (
                    <p className="p-3 text-sm text-muted-foreground">{kind === 'logo' ? 'No logo found.' : 'No screenshot captured.'}</p>
                )}
            </div>
            <div className="mt-2">
                <input id={id} ref={input} type="file" accept={`${uploads.mimes.join(',')},.svg`} className="sr-only" onChange={(e) => pick(e.target.files?.[0])} aria-describedby={`${id}-err`} />
                <Button type="button" variant="secondary" size="sm" disabled={busy} onClick={() => input.current?.click()}>
                    {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <ImagePlus className="h-4 w-4" aria-hidden="true" />}
                    {busy ? 'Uploading image...' : previewSrc ? `Replace ${kind}` : `Upload ${kind}`}
                </Button>
                <p className="mt-1 text-xs text-muted-foreground">PNG, JPEG, WebP, GIF or SVG, up to {Math.round((kind === 'logo' ? uploads.logo_max_bytes : uploads.screenshot_max_bytes) / 1024 / 1024)} MB.</p>
                <FieldError id={`${id}-err`} message={local ?? errors} />
            </div>
        </div>
    );
}

export default function Preview({ submission, draft, provenance, unmatched_categories, assets, options, uploads, urls, duplicate }: Props) {
    const [processing, setProcessing] = useState(false);
    const serverErrors = usePage().props.errors as Record<string, string>;
    const [lastUpload, setLastUpload] = useState<'logo' | 'screenshot' | null>(null);
    const [customTech, setCustomTech] = useState('');
    const [customAlt, setCustomAlt] = useState('');

    const defaults: PreviewFormValues = {
        name: draft.name,
        tagline: draft.tagline,
        description: draft.description,
        categories: draft.categories,
        tags: draft.tags.join(', '),
        features: draft.features.map((value) => ({ value })),
        pricing_model: (L.pricingModels as readonly string[]).includes(draft.pricing_model) ? (draft.pricing_model as PreviewFormValues['pricing_model']) : 'unknown',
        starting_price: draft.starting_price ?? '',
        affiliate_commission: draft.affiliate_commission ?? '',
        promo_code: draft.promo_code ?? '',
        promo_description: draft.promo_description ?? '',
        launch_mode: 'existing',
        launch_date: '',
        founders: (draft.founders ?? []).join(', '),
        tech_stack: draft.tech_stack ?? [],
        indie_tags: draft.indie_tags ?? [],
        alternatives_to: draft.alternatives_to ?? [],
        is_unique: draft.is_unique ?? false,
        status_badges: draft.status_badges ?? [],
        links: draft.links,
    };

    const recommendDeal = submission.recommend_deal ?? false;
    const schema = useMemo(() => makePreviewSchema({ checkDeal: recommendDeal }), [recommendDeal]);
    const form = useForm<PreviewFormValues>({ resolver: zodResolver(schema), defaultValues: defaults });
    const { register, control, handleSubmit, setError, setFocus, watch, formState } = form;
    const { errors, dirtyFields } = formState;
    const features = useFieldArray({ control, name: 'features' });
    const links = useFieldArray({ control, name: 'links' });
    const values = watch();

    // Holds the checked form while the "add a deal?" popup is open; null when it is closed.
    const [withoutDeal, setWithoutDeal] = useState<PreviewFormValues | null>(null);
    const addingDeal = useRef(false);

    const send = (v: PreviewFormValues) => {
        router.post(urls.submit, toPayload(v), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errs: Record<string, string>) => {
                Object.entries(errs).forEach(([k, message]) => {
                    const field = k.replace(/^tags\.\d+$/, 'tags') as FieldPath<PreviewFormValues>;
                    setError(field, { type: 'server', message });
                });
            },
        });
    };

    const submit = handleSubmit((v) => (recommendDeal && !toPayload(v).promo_description ? setWithoutDeal(v) : send(v)));

    const invalid = (n: keyof PreviewFormValues) => (errors[n] ? true : undefined);
    const badge = (n: keyof PreviewFormValues, prov: string) => <SourceBadge info={provenance[prov]} edited={!!dirtyFields[n]} />;
    const catLimit = L.categories.maxItems;

    return (
        <PublicLayout>
            <Head title="Review your listing" />
            <AdminFlash />
            <div className="mx-auto max-w-5xl px-4 py-10">
                <h1 className="text-2xl font-semibold tracking-tight">Review your listing</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    We drafted this from <span className="font-medium text-foreground">{submission.domain}</span>. Check it, fix anything that is wrong, then send it for review. Nothing is public until a moderator approves it.
                </p>

                {duplicate && (
                    <p role="alert" className="mt-4 rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm">
                        {duplicate.message} You can&apos;t submit this website right now.
                    </p>
                )}

                <div className="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <form onSubmit={submit} noValidate className="space-y-6" aria-label="Listing details">
                        <Card>
                            <CardHeader>
                                <CardTitle>Basics</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div>
                                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                        <Label htmlFor="name" className="mb-0">Name</Label>
                                        {badge('name', 'name')}
                                    </div>
                                    <Input id="name" maxLength={L.name + 50} {...register('name')} aria-invalid={invalid('name')} aria-describedby="name-error" />
                                    <FieldError id="name-error" message={errors.name?.message} />
                                </div>
                                <div>
                                    <Label htmlFor="website" className="mb-1.5">Website</Label>
                                    <Input id="website" value={submission.website_url} readOnly aria-describedby="website-help" />
                                    <p id="website-help" className="mt-1 text-xs text-muted-foreground">This is the address you submitted. It can&apos;t be changed here.</p>
                                </div>
                                <div>
                                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                        <Label htmlFor="tagline" className="mb-0">Tagline</Label>
                                        {badge('tagline', 'tagline')}
                                        <span className="ml-auto text-xs text-muted-foreground" aria-hidden="true">{values.tagline.length}/{L.tagline}</span>
                                    </div>
                                    <Input id="tagline" {...register('tagline')} aria-invalid={invalid('tagline')} aria-describedby="tagline-error" />
                                    <FieldError id="tagline-error" message={errors.tagline?.message} />
                                </div>
                                <div>
                                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                        <Label htmlFor="description" className="mb-0">Description</Label>
                                        {badge('description', 'description')}
                                        <span className="ml-auto text-xs text-muted-foreground" aria-hidden="true">{values.description.length}/{L.description}</span>
                                    </div>
                                    <Textarea id="description" rows={8} {...register('description')} aria-invalid={invalid('description')} aria-describedby="description-error description-help" />
                                    <p id="description-help" className="mt-1 text-xs text-muted-foreground">Plain text. Line breaks are kept; HTML is not supported.</p>
                                    <FieldError id="description-error" message={errors.description?.message} />
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                            <Label htmlFor="pricing_model" className="mb-0">Pricing</Label>
                                            {badge('pricing_model', 'pricing_model')}
                                        </div>
                                        <NativeSelect id="pricing_model" {...register('pricing_model')} aria-invalid={invalid('pricing_model')}>
                                            {options.pricing.map((p) => (
                                                <option key={p} value={p}>{p === 'unknown' ? 'Not sure / not stated' : p.charAt(0).toUpperCase() + p.slice(1)}</option>
                                            ))}
                                        </NativeSelect>
                                        <FieldError message={errors.pricing_model?.message} />
                                    </div>

                                    <div>
                                        <Label htmlFor="launch_mode" className="mb-1.5">Launch status</Label>
                                        <NativeSelect id="launch_mode" {...register('launch_mode')}>
                                            <option value="existing">Already launched / Existing product</option>
                                            <option value="scheduled">Schedule a launch date</option>
                                        </NativeSelect>
                                    </div>
                                </div>

                                {values.launch_mode === 'scheduled' && (
                                    <div className="rounded-lg border border-border bg-muted/30 p-4 sm:w-1/2">
                                        <Label htmlFor="launch_date" className="mb-1.5">Select launch date</Label>
                                        <Input
                                            id="launch_date"
                                            type="date"
                                            min={new Date().toISOString().slice(0, 10)}
                                            {...register('launch_date')}
                                            aria-invalid={invalid('launch_date')}
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Your product will appear in Upcoming Launches once approved.
                                        </p>
                                        <FieldError message={errors.launch_date?.message} />
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Categories and tags</CardTitle>
                                <CardDescription>Pick up to {catLimit} categories from our list.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <Controller
                                    control={control}
                                    name="categories"
                                    render={({ field }) => (
                                        <fieldset aria-describedby="categories-error">
                                            <legend className="mb-1.5 flex flex-wrap items-center gap-2 text-sm font-medium">
                                                Categories <span className="font-normal text-muted-foreground">({field.value.length} of {catLimit})</span>
                                                {badge('categories', 'categories')}
                                            </legend>
                                            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-md border border-border p-2 sm:grid-cols-2">
                                                {options.categories.map((c) => {
                                                    const checked = field.value.includes(c.id);
                                                    return (
                                                        <label key={c.id} className="flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-sm hover:bg-muted">
                                                            <input
                                                                type="checkbox"
                                                                checked={checked}
                                                                disabled={!checked && field.value.length >= catLimit}
                                                                onChange={(e) => field.onChange(e.target.checked ? [...field.value, c.id] : field.value.filter((v) => v !== c.id))}
                                                            />
                                                            {c.name}
                                                        </label>
                                                    );
                                                })}
                                            </div>
                                            {unmatched_categories.length > 0 && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    The analysis also suggested {unmatched_categories.map((c) => `"${c}"`).join(', ')}, which {unmatched_categories.length === 1 ? "isn't" : "aren't"} one of our categories. Pick the closest match above.
                                                </p>
                                            )}
                                            <FieldError id="categories-error" message={errors.categories?.message} />
                                        </fieldset>
                                    )}
                                />
                                <div>
                                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                        <Label htmlFor="tags" className="mb-0">Tags</Label>
                                        {badge('tags', 'tags')}
                                    </div>
                                    <Input id="tags" {...register('tags')} placeholder="notes, teams, markdown" aria-invalid={invalid('tags')} aria-describedby="tags-help tags-error" />
                                    <p id="tags-help" className="mt-1 text-xs text-muted-foreground">Separate with commas. Up to {L.tags.maxItems} tags, {L.tags.maxLength} characters each.</p>
                                    <FieldError id="tags-error" message={errors.tags?.message} />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle>Features</CardTitle>
                                    {badge('features', 'features')}
                                </div>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-2">
                                    {features.fields.map((f, i) => (
                                        <li key={f.id} className="flex items-start gap-2">
                                            <div className="flex-1">
                                                <Label htmlFor={`feature-${i}`} className="sr-only">Feature {i + 1}</Label>
                                                <Input id={`feature-${i}`} {...register(`features.${i}.value` as const)} aria-invalid={errors.features?.[i]?.value ? true : undefined} />
                                                <FieldError message={errors.features?.[i]?.value?.message} />
                                            </div>
                                            <Button type="button" variant="ghost" size="icon" aria-label={`Remove feature ${i + 1}`} onClick={() => features.remove(i)}>
                                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                                <FieldError message={errors.features?.message ?? errors.features?.root?.message} />
                                <Button type="button" variant="secondary" size="sm" className="mt-3" disabled={features.fields.length >= L.features.maxItems} onClick={() => features.append({ value: '' })}>
                                    <Plus className="h-4 w-4" aria-hidden="true" /> Add feature
                                </Button>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Founders &amp; Built With</CardTitle>
                                <CardDescription>Credit the makers and share the tech stack powering this product.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-5">
                                <div>
                                    <Label htmlFor="founders" className="mb-1.5">Founders (comma-separated)</Label>
                                    <Input
                                        id="founders"
                                        placeholder="e.g. Jane Doe, John Smith"
                                        {...register('founders')}
                                        aria-invalid={invalid('founders')}
                                    />
                                    <p className="mt-1 text-xs text-muted-foreground">Add up to 10 founder names or handles separated by commas.</p>
                                    <FieldError message={errors.founders?.message} />
                                </div>

                                <div>
                                    <Label className="mb-1.5">Built with (select or add your own)</Label>
                                    <Controller
                                        control={control}
                                        name="tech_stack"
                                        render={({ field }) => {
                                            const selected = field.value ?? [];
                                            const toggle = (item: string) => {
                                                if (selected.includes(item)) {
                                                    field.onChange(selected.filter((x) => x !== item));
                                                } else if (selected.length < 20) {
                                                    field.onChange([...selected, item]);
                                                }
                                            };
                                            const addCustom = () => {
                                                const clean = customTech.trim();
                                                if (!clean || selected.length >= 20) return;
                                                if (!selected.some((x) => x.toLowerCase() === clean.toLowerCase())) {
                                                    field.onChange([...selected, clean]);
                                                }
                                                setCustomTech('');
                                            };
                                            const customSelected = selected.filter((s) => !TECH_STACK_PRESETS.includes(s));

                                            return (
                                                <div className="space-y-3">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {TECH_STACK_PRESETS.map((tech) => {
                                                            const active = selected.includes(tech);
                                                            return (
                                                                <button
                                                                    key={tech}
                                                                    type="button"
                                                                    onClick={() => toggle(tech)}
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
                                                        {customSelected.map((tech) => (
                                                            <button
                                                                key={tech}
                                                                type="button"
                                                                onClick={() => toggle(tech)}
                                                                className="rounded-full border border-primary bg-primary px-3 py-1 text-xs font-medium text-primary-foreground"
                                                            >
                                                                ✓ {tech} ×
                                                            </button>
                                                        ))}
                                                    </div>

                                                    <div className="flex items-center gap-2">
                                                        <Input
                                                            value={customTech}
                                                            onChange={(e) => setCustomTech(e.target.value)}
                                                            onKeyDown={(e) => {
                                                                if (e.key === 'Enter') {
                                                                    e.preventDefault();
                                                                    addCustom();
                                                                }
                                                            }}
                                                            placeholder="Add custom technology (e.g. Inertia, Svelte, Claude)..."
                                                            className="max-w-sm"
                                                        />
                                                        <Button type="button" variant="secondary" size="sm" onClick={addCustom}>
                                                            <Plus className="mr-1 h-3.5 w-3.5" aria-hidden="true" />
                                                            Add
                                                        </Button>
                                                    </div>
                                                </div>
                                            );
                                        }}
                                    />
                                    <FieldError message={errors.tech_stack?.message} />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="starting_price" className="mb-1.5">Starting price (optional)</Label>
                                        <Input
                                            id="starting_price"
                                            placeholder="e.g. $9/mo or $49 lifetime"
                                            maxLength={40}
                                            {...register('starting_price')}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="affiliate_commission" className="mb-1.5">Affiliate commission (optional)</Label>
                                        <Input
                                            id="affiliate_commission"
                                            placeholder="e.g. 30% recurring"
                                            maxLength={60}
                                            {...register('affiliate_commission')}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="promo_description" className="mb-1.5">
                                            Deal / perk description{' '}
                                            <span className="font-normal text-muted-foreground">{recommendDeal ? '(recommended)' : '(optional)'}</span>
                                        </Label>
                                        <Input
                                            id="promo_description"
                                            placeholder="e.g. 30% off your first 3 months"
                                            maxLength={DEAL_MAX}
                                            aria-invalid={invalid('promo_description')}
                                            aria-describedby={errors.promo_description ? 'promo_description-error promo_description-hint' : 'promo_description-hint'}
                                            {...register('promo_description')}
                                        />
                                        <p id="promo_description-hint" className="mt-1 text-xs text-muted-foreground">
                                            Optional. Shown on /deals once your listing is approved. Automatic perks need no code.
                                        </p>
                                        <FieldError id="promo_description-error" message={errors.promo_description?.message} />
                                    </div>
                                    <div>
                                        <Label htmlFor="promo_code" className="mb-1.5">
                                            Promo code <span className="font-normal text-muted-foreground">(optional)</span>
                                        </Label>
                                        <Input
                                            id="promo_code"
                                            placeholder="e.g. MICROSAAS30"
                                            maxLength={60}
                                            aria-invalid={invalid('promo_code')}
                                            aria-describedby="promo_code-hint"
                                            {...register('promo_code')}
                                        />
                                        <p id="promo_code-hint" className="mt-1 text-xs text-muted-foreground">
                                            Leave empty if the perk applies automatically.
                                        </p>
                                        <FieldError message={errors.promo_code?.message} />
                                    </div>
                                </div>

                                <div>
                                    <Label className="mb-1.5">Indie milestones (optional)</Label>
                                    <Controller
                                        control={control}
                                        name="indie_tags"
                                        render={({ field }) => {
                                            const selected = field.value ?? [];
                                            const toggle = (tag: string) =>
                                                field.onChange(selected.includes(tag) ? selected.filter((x) => x !== tag) : [...selected, tag]);
                                            return (
                                                <div className="flex flex-wrap gap-1.5">
                                                    {INDIE_TAG_PRESETS.map((tag) => {
                                                        const active = selected.includes(tag);
                                                        return (
                                                            <button
                                                                key={tag}
                                                                type="button"
                                                                onClick={() => toggle(tag)}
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
                                            );
                                        }}
                                    />
                                </div>

                                <div>
                                    <Label className="mb-1.5">
                                        Alternative to <span className="text-destructive">*</span> (pick 1–3 established tools)
                                    </Label>
                                    <label className="mb-2 flex items-start gap-2 text-sm text-muted-foreground">
                                        <input type="checkbox" className="mt-0.5 rounded border-border" {...register('is_unique')} />
                                        <span>
                                            <span className="font-medium text-foreground">This product is unique</span>: there is no established tool it
                                            replaces. It will be shown with a “Unique” badge instead of an alternatives list.
                                        </span>
                                    </label>
                                    {!values.is_unique && (
                                    <Controller
                                        control={control}
                                        name="alternatives_to"
                                        render={({ field }) => {
                                            const selected = field.value ?? [];
                                            const toggle = (tool: string) => {
                                                if (selected.includes(tool)) {
                                                    field.onChange(selected.filter((x) => x !== tool));
                                                } else if (selected.length < 3) {
                                                    field.onChange([...selected, tool]);
                                                }
                                            };
                                            const addCustom = () => {
                                                const clean = customAlt.trim();
                                                if (!clean || selected.length >= 3) return;
                                                if (!selected.some((x) => x.toLowerCase() === clean.toLowerCase())) {
                                                    field.onChange([...selected, clean]);
                                                }
                                                setCustomAlt('');
                                            };
                                            const customSelected = selected.filter((s) => !ALTERNATIVE_TOOL_PRESETS.includes(s));
                                            return (
                                                <div className="space-y-2.5">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {ALTERNATIVE_TOOL_PRESETS.map((tool) => {
                                                            const active = selected.includes(tool);
                                                            return (
                                                                <button
                                                                    key={tool}
                                                                    type="button"
                                                                    disabled={!active && selected.length >= 3}
                                                                    onClick={() => toggle(tool)}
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
                                                        {customSelected.map((tool) => (
                                                            <button
                                                                key={tool}
                                                                type="button"
                                                                onClick={() => toggle(tool)}
                                                                className="rounded-full border border-primary bg-primary px-3 py-1 text-xs font-medium text-primary-foreground"
                                                            >
                                                                ✓ {tool} ×
                                                            </button>
                                                        ))}
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <Input
                                                            value={customAlt}
                                                            onChange={(e) => setCustomAlt(e.target.value)}
                                                            onKeyDown={(e) => {
                                                                if (e.key === 'Enter') {
                                                                    e.preventDefault();
                                                                    addCustom();
                                                                }
                                                            }}
                                                            placeholder="Other tool (e.g. Typeform, Loom)..."
                                                            className="max-w-xs"
                                                        />
                                                        <Button type="button" variant="secondary" size="sm" disabled={selected.length >= 3} onClick={addCustom}>
                                                            <Plus className="mr-1 h-3.5 w-3.5" aria-hidden="true" />
                                                            Add
                                                        </Button>
                                                    </div>
                                                </div>
                                            );
                                        }}
                                    />
                                    )}
                                    <FieldError message={errors.alternatives_to?.message ?? errors.alternatives_to?.root?.message} />
                                </div>

                                <div>
                                    <Label className="mb-1.5">Founder feedback &amp; status badges (optional)</Label>
                                    <Controller
                                        control={control}
                                        name="status_badges"
                                        render={({ field }) => {
                                            const selected = field.value ?? [];
                                            const toggle = (key: string) => {
                                                field.onChange(
                                                    selected.includes(key)
                                                        ? selected.filter((x) => x !== key)
                                                        : [...selected, key],
                                                );
                                            };
                                            return (
                                                <div className="flex flex-wrap gap-2">
                                                    {FOUNDER_BADGES.map((b) => {
                                                        const active = selected.includes(b.key);
                                                        return (
                                                            <button
                                                                key={b.key}
                                                                type="button"
                                                                onClick={() => toggle(b.key)}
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
                                            );
                                        }}
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle>Links</CardTitle>
                                    {badge('links', 'links')}
                                </div>
                                <CardDescription>Social profiles and other pages we found on your site.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-3">
                                    {links.fields.map((f, i) => (
                                        <li key={f.id} className="flex items-start gap-2">
                                            <div className="grid flex-1 gap-2 sm:grid-cols-[10rem_1fr]">
                                                <div>
                                                    <Label htmlFor={`link-label-${i}`} className="sr-only">Link {i + 1} label</Label>
                                                    <Input id={`link-label-${i}`} placeholder="Label" {...register(`links.${i}.label` as const)} aria-invalid={errors.links?.[i]?.label ? true : undefined} />
                                                    <FieldError message={errors.links?.[i]?.label?.message} />
                                                </div>
                                                <div>
                                                    <Label htmlFor={`link-url-${i}`} className="sr-only">Link {i + 1} address</Label>
                                                    <Input id={`link-url-${i}`} type="url" inputMode="url" placeholder="https://" {...register(`links.${i}.url` as const)} aria-invalid={errors.links?.[i]?.url ? true : undefined} />
                                                    <FieldError message={errors.links?.[i]?.url?.message} />
                                                </div>
                                            </div>
                                            <Button type="button" variant="ghost" size="icon" aria-label={`Remove link ${i + 1}`} onClick={() => links.remove(i)}>
                                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                                <FieldError message={errors.links?.message ?? errors.links?.root?.message} />
                                <Button type="button" variant="secondary" size="sm" className="mt-3" disabled={links.fields.length >= L.links.maxItems} onClick={() => links.append({ label: '', url: '' })}>
                                    <Plus className="h-4 w-4" aria-hidden="true" /> Add link
                                </Button>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing || !!duplicate}>
                                {processing ? 'Submitting...' : 'Submit for review'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={urls.progress}>Back</Link>
                            </Button>
                        </div>
                    </form>

                    <aside className="space-y-6" aria-label="Images and preview">
                        <Card>
                            <CardContent className="space-y-5 pt-5">
                                <ImageUpload uploads={uploads} kind="logo" label="Logo" url={urls.logo} src={assets.logo_url} alt={`Logo for ${values.name || submission.domain}`} source={provenance.logo} errors={lastUpload === 'logo' ? serverErrors.file : undefined} onAttempt={() => setLastUpload('logo')} />
                                <ImageUpload uploads={uploads} kind="screenshot" label="Screenshot" url={urls.screenshot} src={assets.screenshot_url} alt={`Screenshot of ${submission.domain}`} source={provenance.screenshot} errors={lastUpload === 'screenshot' ? serverErrors.file : undefined} onAttempt={() => setLastUpload('screenshot')} />
                                {urls.gallery && (
                                    <ExtraScreenshotsUpload
                                        submissionId={submission.id}
                                        uploadUrl={urls.gallery}
                                        initial={assets.gallery ?? []}
                                    />
                                )}
                            </CardContent>
                        </Card>
                        <Card aria-label="How your listing will look">
                            <CardHeader>
                                <CardTitle>How it will look</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <p className="font-semibold">{values.name || 'Untitled product'}</p>
                                {values.tagline && <p className="text-sm text-muted-foreground">{values.tagline}</p>}
                                {/* Plain text with line breaks, never HTML. */}
                                {values.description && <p className="mt-3 whitespace-pre-line text-sm">{values.description}</p>}
                            </CardContent>
                        </Card>
                    </aside>
                </div>
            </div>

            <Dialog open={withoutDeal !== null} onOpenChange={(open) => !open && setWithoutDeal(null)}>
                <DialogContent
                    onCloseAutoFocus={(e) => {
                        if (!addingDeal.current) return;
                        e.preventDefault();
                        addingDeal.current = false;
                        setFocus('promo_description');
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Add a deal before you submit?</DialogTitle>
                        <DialogDescription>
                            We recommend it: a deal can make approval easier and bring your listing more visitors.
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        <li>Your product also appears on the Deals page.</li>
                        <li>Visitors get a reason to try it now.</li>
                        <li>It can be small, like &ldquo;30% off your first 3 months&rdquo; or &ldquo;Free extra seat for teams&rdquo;.</li>
                    </ul>
                    <DialogFooter className="flex-col-reverse sm:flex-row">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                if (withoutDeal) send(withoutDeal);
                                setWithoutDeal(null);
                            }}
                        >
                            Submit without a deal
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                addingDeal.current = true;
                                setWithoutDeal(null);
                            }}
                        >
                            Add a deal
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </PublicLayout>
    );
}
