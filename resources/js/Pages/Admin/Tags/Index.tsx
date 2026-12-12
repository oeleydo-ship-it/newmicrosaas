import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { Button } from '@/Components/ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { EmptyState } from '@/Components/ui/EmptyState';
import { FieldError, Input, Label } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import { useToast } from '@/Components/ui/Toast';
import AdminLayout from '@/Layouts/AdminLayout';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, router } from '@inertiajs/react';
import { Pencil, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

interface TagRow {
    id: number;
    name: string;
    slug: string;
    products_count: number;
}

const schema = z.object({ name: z.string().trim().min(1, 'Name is required.').max(100, 'Max 100 characters.') });
type Values = z.infer<typeof schema>;

function NameForm({ initial, submitLabel, onSubmit, processing, serverError }: { initial: string; submitLabel: string; onSubmit: (v: Values) => void; processing: boolean; serverError?: string }) {
    const { register, handleSubmit, formState } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { name: initial } });
    const message = formState.errors.name?.message ?? serverError;
    return (
        <form onSubmit={handleSubmit(onSubmit)} noValidate className="flex flex-wrap items-start gap-2">
            <div className="min-w-48 flex-1">
                <Label htmlFor="tag-name" className="sr-only">Tag name</Label>
                <Input id="tag-name" placeholder="Tag name" {...register('name')} aria-invalid={message ? true : undefined} aria-describedby="tag-name-error" />
                <FieldError id="tag-name-error" message={message} />
            </div>
            <Button type="submit" disabled={processing}>{submitLabel}</Button>
        </form>
    );
}

export default function Index({ tags, filters }: { tags: { data: TagRow[]; links: PaginationLink[]; total: number }; filters: { q: string } }) {
    const { toast } = useToast();
    const [q, setQ] = useState(filters.q);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [rename, setRename] = useState<TagRow | null>(null);
    const [remove, setRemove] = useState<TagRow | null>(null);

    const opts = (done?: () => void) => ({
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onSuccess: () => {
            setError(undefined);
            done?.();
        },
        onError: (errs: Record<string, string>) => {
            const message = Object.values(errs)[0];
            setError(message);
            toast({ title: 'Action failed', description: message, variant: 'destructive' });
        },
    });

    return (
        <AdminLayout>
            <Head title="Tags" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Tags</h1>

            <section aria-labelledby="new-tag" className="mb-6">
                <h2 id="new-tag" className="mb-2 text-sm font-medium">New tag</h2>
                <NameForm key={tags.total} initial="" submitLabel="Add tag" processing={processing} serverError={rename ? undefined : error} onSubmit={(v) => router.post('/admin/tags', v, opts())} />
            </section>

            <form
                role="search"
                className="mb-4 flex gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/admin/tags', { q: q || undefined }, { preserveState: true, replace: true });
                }}
            >
                <Label htmlFor="tag-search" className="sr-only">Search tags</Label>
                <Input id="tag-search" type="search" placeholder="Search tags" value={q} onChange={(e) => setQ(e.target.value)} maxLength={100} />
                <Button type="submit" variant="secondary">Search</Button>
            </form>

            {tags.data.length === 0 ? (
                <EmptyState icon={<Tags className="h-6 w-6" aria-hidden="true" />} title="No tags found" description="Create a tag above." />
            ) : (
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Tags</caption>
                        <thead className="bg-muted text-xs uppercase text-muted-foreground">
                            <tr>
                                <th scope="col" className="px-4 py-2">Name</th>
                                <th scope="col" className="px-4 py-2">Slug</th>
                                <th scope="col" className="px-4 py-2">Products</th>
                                <th scope="col" className="px-4 py-2 text-right"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {tags.data.map((t) => (
                                <tr key={t.id}>
                                    <td className="px-4 py-2 font-medium">{t.name}</td>
                                    <td className="px-4 py-2 text-muted-foreground">{t.slug}</td>
                                    <td className="px-4 py-2">{t.products_count}</td>
                                    <td className="px-4 py-2 text-right">
                                        <Button variant="ghost" size="icon" aria-label={`Rename ${t.name}`} onClick={() => { setError(undefined); setRename(t); }}>
                                            <Pencil className="h-4 w-4" aria-hidden="true" />
                                        </Button>
                                        <Button variant="ghost" size="icon" aria-label={`Delete ${t.name}`} onClick={() => { setError(undefined); setRemove(t); }}>
                                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination links={tags.links} className="mt-4" />

            {rename && (
                <Dialog open onOpenChange={(o) => !o && setRename(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Rename &quot;{rename.name}&quot;</DialogTitle>
                            <DialogDescription>The slug stays the same so existing links keep working.</DialogDescription>
                        </DialogHeader>
                        <NameForm initial={rename.name} submitLabel="Save name" processing={processing} serverError={error} onSubmit={(v) => router.put(`/admin/tags/${rename.id}`, v, opts(() => setRename(null)))} />
                    </DialogContent>
                </Dialog>
            )}

            {remove && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setRemove(null)}
                    title={`Delete "${remove.name}"?`}
                    description={remove.products_count > 0 ? `It will be removed from ${remove.products_count} product(s). This cannot be undone.` : 'This cannot be undone.'}
                    confirmLabel="Delete tag"
                    destructive
                    processing={processing}
                    error={error}
                    onConfirm={() => router.delete(`/admin/tags/${remove.id}`, opts(() => setRemove(null)))}
                />
            )}
        </AdminLayout>
    );
}
