import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { Button } from '@/Components/ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { EmptyState } from '@/Components/ui/EmptyState';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { useToast } from '@/Components/ui/Toast';
import AdminLayout from '@/Layouts/AdminLayout';
import { CategoryIcon } from '@/lib/categoryIcons';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, FolderTree, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { FieldPath, useForm } from 'react-hook-form';
import { z } from 'zod';

interface Cat {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    sort_order: number;
    seo_title: string | null;
    seo_description: string | null;
    depth: number;
    products_count: number;
    children_count: number;
}

/** Client mirror of App\Http\Requests\Admin\CategoryRequest. */
const schema = z.object({
    name: z.string().trim().min(1, 'Name is required.').max(255, 'Max 255 characters.'),
    slug: z.string().max(200).regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, 'Lowercase letters, numbers and single hyphens only.').or(z.literal('')),
    description: z.string().trim().min(10, 'Describe the category in at least 10 characters.').max(2000, 'Max 2000 characters.'),
    icon: z.string(),
    parent_id: z.string(),
    sort_order: z.string().regex(/^\d{0,6}$/, 'Whole number, 0 or more.'),
    seo_title: z.string().max(255, 'Max 255 characters.'),
    seo_description: z.string().max(500, 'Max 500 characters.'),
});
type Values = z.infer<typeof schema>;

/** Ids of `id` and everything below it (so the parent picker can't offer a cycle; the server re-checks). */
function subtreeIds(all: Cat[], id: number): Set<number> {
    const out = new Set<number>([id]);
    let grew = true;
    while (grew) {
        grew = false;
        for (const c of all) {
            if (c.parent_id !== null && out.has(c.parent_id) && !out.has(c.id)) {
                out.add(c.id);
                grew = true;
            }
        }
    }
    return out;
}

function CategoryForm({ all, icons, editing, onDone }: { all: Cat[]; icons: string[]; editing: Cat | null; onDone: () => void }) {
    const [processing, setProcessing] = useState(false);
    const { register, handleSubmit, setError, formState: { errors } } = useForm<Values>({
        resolver: zodResolver(schema),
        defaultValues: {
            name: editing?.name ?? '',
            slug: editing?.slug ?? '',
            description: editing?.description ?? '',
            icon: editing?.icon ?? '',
            parent_id: editing?.parent_id ? String(editing.parent_id) : '',
            sort_order: String(editing?.sort_order ?? 0),
            seo_title: editing?.seo_title ?? '',
            seo_description: editing?.seo_description ?? '',
        },
    });
    const blocked = editing ? subtreeIds(all, editing.id) : new Set<number>();

    const submit = handleSubmit((v) => {
        const payload = { ...v, parent_id: v.parent_id === '' ? null : Number(v.parent_id), sort_order: v.sort_order === '' ? 0 : Number(v.sort_order), icon: v.icon || null };
        const opts = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: onDone,
            onError: (errs: Record<string, string>) => Object.entries(errs).forEach(([k, message]) => setError(k as FieldPath<Values>, { type: 'server', message })),
        };
        if (editing) router.put(`/admin/categories/${editing.id}`, payload, opts);
        else router.post('/admin/categories', payload, opts);
    });

    const field = (name: keyof Values, label: string, input: React.ReactNode) => (
        <div>
            <Label htmlFor={`cat-${name}`}>{label}</Label>
            {input}
            <FieldError id={`cat-${name}-error`} message={errors[name]?.message} />
        </div>
    );
    const aria = (name: keyof Values) => ({ id: `cat-${name}`, 'aria-invalid': errors[name] ? true : undefined, 'aria-describedby': `cat-${name}-error` });

    return (
        <form onSubmit={submit} noValidate className="space-y-3">
            {field('name', 'Name', <Input {...register('name')} {...aria('name')} />)}
            {field('slug', 'Slug', <Input {...register('slug')} {...aria('slug')} placeholder="generated from the name when empty" />)}
            {field('description', 'Description', <Textarea rows={3} {...register('description')} {...aria('description')} />)}
            <div className="grid gap-3 sm:grid-cols-2">
                {field('parent_id', 'Parent category', (
                    <NativeSelect {...register('parent_id')} {...aria('parent_id')}>
                        <option value="">None (top level)</option>
                        {all.filter((c) => !blocked.has(c.id)).map((c) => (
                            <option key={c.id} value={c.id}>{`${'\u2014 '.repeat(c.depth)}${c.name}`}</option>
                        ))}
                    </NativeSelect>
                ))}
                {field('icon', 'Icon', (
                    <NativeSelect {...register('icon')} {...aria('icon')}>
                        <option value="">Default (folder)</option>
                        {icons.map((i) => <option key={i} value={i}>{i}</option>)}
                    </NativeSelect>
                ))}
            </div>
            {field('sort_order', 'Sort order', <Input type="number" min={0} inputMode="numeric" {...register('sort_order')} {...aria('sort_order')} />)}
            {field('seo_title', 'SEO title', <Input {...register('seo_title')} {...aria('seo_title')} />)}
            {field('seo_description', 'SEO description', <Textarea rows={2} {...register('seo_description')} {...aria('seo_description')} />)}
            <Button type="submit" disabled={processing}>{processing ? 'Saving...' : editing ? 'Save category' : 'Create category'}</Button>
        </form>
    );
}

export default function Index({ categories, icons }: { categories: Cat[]; icons: string[] }) {
    const { toast } = useToast();
    const [form, setForm] = useState<{ editing: Cat | null } | null>(null);
    const [remove, setRemove] = useState<Cat | null>(null);
    const [reassign, setReassign] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    // Siblings share a parent; first/last of each sibling group can't move further.
    const siblings = (c: Cat) => categories.filter((x) => x.parent_id === c.parent_id);

    const move = (c: Cat, direction: 'up' | 'down') =>
        router.post(`/admin/categories/${c.id}/move`, { direction }, {
            preserveScroll: true,
            onError: (errs) => toast({ title: 'Could not move category', description: Object.values(errs)[0], variant: 'destructive' }),
        });

    const doDelete = () => {
        if (!remove) return;
        router.delete(`/admin/categories/${remove.id}`, {
            data: reassign ? { reassign_to: Number(reassign) } : {},
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setRemove(null),
            onError: (errs) => {
                const message = errs.category ?? errs.reassign_to ?? Object.values(errs)[0];
                setError(message);
                toast({ title: 'Could not delete category', description: message, variant: 'destructive' });
            },
        });
    };

    return (
        <AdminLayout>
            <Head title="Categories" />
            <div className="mb-6 flex items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Categories</h1>
                <Button onClick={() => setForm({ editing: null })}>
                    <Plus className="h-4 w-4" aria-hidden="true" /> New category
                </Button>
            </div>

            {categories.length === 0 ? (
                <EmptyState icon={<FolderTree className="h-6 w-6" aria-hidden="true" />} title="No categories yet" description="Create the first category." />
            ) : (
                <ul className="divide-y divide-border rounded-lg border border-border">
                    {categories.map((c) => {
                        const sibs = siblings(c);
                        const idx = sibs.findIndex((s) => s.id === c.id);
                        return (
                            <li key={c.id} className="flex items-center gap-3 px-4 py-3" style={{ paddingLeft: `${1 + c.depth * 1.5}rem` }}>
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary-soft text-primary">
                                    <CategoryIcon name={c.icon} className="h-4 w-4" />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <div className="truncate font-medium">{c.name}</div>
                                    <div className="truncate text-xs text-muted-foreground">/{c.slug} &middot; {c.products_count} product(s)</div>
                                </div>
                                <div className="flex shrink-0 items-center">
                                    <Button variant="ghost" size="icon" aria-label={`Move ${c.name} up`} disabled={idx <= 0} onClick={() => move(c, 'up')}>
                                        <ArrowUp className="h-4 w-4" aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" aria-label={`Move ${c.name} down`} disabled={idx === sibs.length - 1} onClick={() => move(c, 'down')}>
                                        <ArrowDown className="h-4 w-4" aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" aria-label={`Edit ${c.name}`} onClick={() => setForm({ editing: c })}>
                                        <Pencil className="h-4 w-4" aria-hidden="true" />
                                    </Button>
                                    <Button variant="ghost" size="icon" aria-label={`Delete ${c.name}`} onClick={() => { setError(undefined); setReassign(''); setRemove(c); }}>
                                        <Trash2 className="h-4 w-4" aria-hidden="true" />
                                    </Button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}

            {form && (
                <Dialog open onOpenChange={(o) => !o && setForm(null)}>
                    <DialogContent className="max-h-[90vh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>{form.editing ? `Edit ${form.editing.name}` : 'New category'}</DialogTitle>
                            <DialogDescription>Parent, icon and SEO fields are optional.</DialogDescription>
                        </DialogHeader>
                        <CategoryForm all={categories} icons={icons} editing={form.editing} onDone={() => setForm(null)} />
                    </DialogContent>
                </Dialog>
            )}

            {remove && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setRemove(null)}
                    title={`Delete "${remove.name}"?`}
                    description={
                        remove.children_count > 0
                            ? 'This category has subcategories. Move or delete them first.'
                            : remove.products_count > 0
                              ? `It has ${remove.products_count} product(s). Choose a category to move them to.`
                              : 'This cannot be undone.'
                    }
                    confirmLabel="Delete category"
                    destructive
                    processing={processing}
                    error={error}
                    onConfirm={doDelete}
                >
                    {remove.products_count > 0 && remove.children_count === 0 && (
                        <div className="mb-2">
                            <Label htmlFor="reassign">Move products to</Label>
                            <NativeSelect id="reassign" value={reassign} onChange={(e) => setReassign(e.target.value)}>
                                <option value="">Choose a category...</option>
                                {categories.filter((c) => c.id !== remove.id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </NativeSelect>
                        </div>
                    )}
                </ConfirmDialog>
            )}
        </AdminLayout>
    );
}
