import { StatusBadge } from '@/Components/admin/StatusBadge';
import { Button } from '@/Components/ui/Button';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { router } from '@inertiajs/react';
import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Controller, FieldPath, useFieldArray, useForm } from 'react-hook-form';
import { PRICING, ProductFormValues, productSchema, TYPES } from './schema';

export interface Option {
    id: number;
    name: string;
}

export interface ProductFormProps {
    options: { categories: Option[]; tags: Option[]; pricing: string[]; types: string[] };
    /** Present when editing. */
    product?: ProductFormValues & { id: number; status: string; is_featured: boolean };
}

/** Scrollable, filterable checkbox list for many-to-many ids. */
function CheckList({ label, options, value, onChange, error }: { label: string; options: Option[]; value: number[]; onChange: (v: number[]) => void; error?: string }) {
    const [filter, setFilter] = useState('');
    const shown = options.filter((o) => o.name.toLowerCase().includes(filter.trim().toLowerCase()));
    const groupId = `${label.replace(/\s/g, '-').toLowerCase()}-group`;

    return (
        <fieldset aria-describedby={error ? `${groupId}-error` : undefined}>
            <legend className="mb-1.5 text-sm font-medium">
                {label} <span className="font-normal text-muted-foreground">({value.length} selected)</span>
            </legend>
            <Input placeholder={`Filter ${label.toLowerCase()}...`} aria-label={`Filter ${label.toLowerCase()}`} value={filter} onChange={(e) => setFilter(e.target.value)} className="mb-2 h-9" />
            <div className="max-h-48 overflow-y-auto rounded-md border border-border p-2">
                {shown.length === 0 && <p className="p-1 text-sm text-muted-foreground">Nothing found.</p>}
                {shown.map((o) => (
                    <label key={o.id} className="flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-sm hover:bg-muted">
                        <input
                            type="checkbox"
                            checked={value.includes(o.id)}
                            onChange={(e) => onChange(e.target.checked ? [...value, o.id] : value.filter((v) => v !== o.id))}
                        />
                        {o.name}
                    </label>
                ))}
            </div>
            <FieldError id={`${groupId}-error`} message={error} />
        </fieldset>
    );
}

export function ProductForm({ options, product }: ProductFormProps) {
    const editing = !!product;
    const [processing, setProcessing] = useState(false);

    const form = useForm<ProductFormValues>({
        resolver: zodResolver(productSchema),
        defaultValues: {
            name: product?.name ?? '',
            slug: product?.slug ?? '',
            tagline: product?.tagline ?? '',
            description: product?.description ?? '',
            website_url: product?.website_url ?? '',
            pricing_model: (product?.pricing_model as ProductFormValues['pricing_model']) ?? 'unknown',
            product_type: (product?.product_type as ProductFormValues['product_type']) ?? 'other',
            status: editing ? undefined : 'draft',
            categories: product?.categories ?? [],
            tags: product?.tags ?? [],
            features: (product?.features ?? []).map((f) => ({ id: f.id, title: f.title, description: f.description ?? '' })),
        },
    });
    const { register, control, handleSubmit, setError, formState } = form;
    const { errors } = formState;
    const features = useFieldArray({ control, name: 'features' });

    const onSubmit = handleSubmit((values) => {
        const payload = { ...values };
        const opts = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errs: Record<string, string>) =>
                Object.entries(errs).forEach(([k, message]) => setError(k as FieldPath<ProductFormValues>, { type: 'server', message })),
        };
        if (editing) router.put(`/admin/products/${product.id}`, payload, opts);
        else router.post('/admin/products', payload, opts);
    });

    const invalid = (name: keyof ProductFormValues) => (errors[name] ? true : undefined);

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label htmlFor="name">Name</Label>
                    <Input id="name" {...register('name')} aria-invalid={invalid('name')} aria-describedby="name-error" />
                    <FieldError id="name-error" message={errors.name?.message} />
                </div>
                <div>
                    <Label htmlFor="slug">Slug</Label>
                    <Input id="slug" {...register('slug')} placeholder="generated from the name when empty" aria-invalid={invalid('slug')} aria-describedby="slug-error" />
                    <FieldError id="slug-error" message={errors.slug?.message} />
                    {editing && <p className="mt-1 text-xs text-muted-foreground">Changing the slug keeps the old URL working via a redirect.</p>}
                </div>
            </div>

            <div>
                <Label htmlFor="tagline">Tagline (short description)</Label>
                <Input id="tagline" {...register('tagline')} aria-invalid={invalid('tagline')} aria-describedby="tagline-error" />
                <FieldError id="tagline-error" message={errors.tagline?.message} />
            </div>

            <div>
                <Label htmlFor="description">Description (long)</Label>
                <Textarea id="description" rows={8} {...register('description')} aria-invalid={invalid('description')} aria-describedby="description-error" />
                <FieldError id="description-error" message={errors.description?.message} />
            </div>

            <div>
                <Label htmlFor="website_url">Website URL</Label>
                <Input id="website_url" type="url" inputMode="url" placeholder="https://" {...register('website_url')} aria-invalid={invalid('website_url')} aria-describedby="website_url-error" />
                <FieldError id="website_url-error" message={errors.website_url?.message} />
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <div>
                    <Label htmlFor="pricing_model">Pricing model</Label>
                    <NativeSelect id="pricing_model" {...register('pricing_model')} aria-invalid={invalid('pricing_model')}>
                        {PRICING.map((p) => (
                            <option key={p} value={p}>{p}</option>
                        ))}
                    </NativeSelect>
                    <FieldError message={errors.pricing_model?.message} />
                </div>
                <div>
                    <Label htmlFor="product_type">Product type</Label>
                    <NativeSelect id="product_type" {...register('product_type')} aria-invalid={invalid('product_type')}>
                        {TYPES.map((t) => (
                            <option key={t} value={t}>{t}</option>
                        ))}
                    </NativeSelect>
                    <FieldError message={errors.product_type?.message} />
                </div>
                <div>
                    {editing ? (
                        <>
                            <span className="mb-1.5 block text-sm font-medium">Status</span>
                            <div className="flex h-10 items-center gap-2">
                                <StatusBadge status={product.status} />
                                <span className="text-xs text-muted-foreground">Change it from the products list.</span>
                            </div>
                        </>
                    ) : (
                        <>
                            <Label htmlFor="status">Create as</Label>
                            <NativeSelect id="status" {...register('status')} aria-invalid={invalid('status')} aria-describedby="status-error">
                                <option value="draft">Draft (hidden)</option>
                                <option value="published">Published (live)</option>
                            </NativeSelect>
                            <FieldError id="status-error" message={errors.status?.message} />
                        </>
                    )}
                </div>
            </div>

            <div className="grid gap-6 md:grid-cols-2">
                <Controller control={control} name="categories" render={({ field }) => <CheckList label="Categories" options={options.categories} value={field.value} onChange={field.onChange} error={errors.categories?.message ?? (errors.categories as { message?: string } | undefined)?.message} />} />
                <Controller control={control} name="tags" render={({ field }) => <CheckList label="Tags" options={options.tags} value={field.value} onChange={field.onChange} error={errors.tags?.message} />} />
            </div>

            <fieldset>
                <legend className="mb-2 text-sm font-medium">Features</legend>
                <ul className="space-y-3">
                    {features.fields.map((f, i) => (
                        <li key={f.id} className="rounded-md border border-border p-3">
                            <div className="flex items-start gap-2">
                                <div className="flex-1 space-y-2">
                                    <div>
                                        <Label htmlFor={`features-${i}-title`} className="sr-only">Feature {i + 1} title</Label>
                                        <Input id={`features-${i}-title`} placeholder="Feature title" {...register(`features.${i}.title` as const)} aria-invalid={errors.features?.[i]?.title ? true : undefined} />
                                        <FieldError message={errors.features?.[i]?.title?.message} />
                                    </div>
                                    <div>
                                        <Label htmlFor={`features-${i}-description`} className="sr-only">Feature {i + 1} description</Label>
                                        <Input id={`features-${i}-description`} placeholder="Short description (optional)" {...register(`features.${i}.description` as const)} />
                                        <FieldError message={errors.features?.[i]?.description?.message} />
                                    </div>
                                </div>
                                <Button type="button" variant="ghost" size="icon" aria-label={`Remove feature ${i + 1}`} onClick={() => features.remove(i)}>
                                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
                <FieldError message={errors.features?.message ?? errors.features?.root?.message} />
                <Button type="button" variant="secondary" size="sm" className="mt-3" disabled={features.fields.length >= 30} onClick={() => features.append({ title: '', description: '' })}>
                    <Plus className="h-4 w-4" aria-hidden="true" /> Add feature
                </Button>
            </fieldset>

            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {processing ? 'Saving...' : editing ? 'Save changes' : 'Create product'}
                </Button>
                <Button type="button" variant="secondary" onClick={() => router.visit('/admin/products')}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}
