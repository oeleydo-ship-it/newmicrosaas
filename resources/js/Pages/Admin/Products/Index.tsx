import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { StatusBadge } from '@/Components/admin/StatusBadge';
import { Button } from '@/Components/ui/Button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/Components/ui/DropdownMenu';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input, Label, NativeSelect } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import { Skeleton } from '@/Components/ui/Skeleton';
import { useToast } from '@/Components/ui/Toast';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { MoreHorizontal, PackageSearch, Plus } from 'lucide-react';
import { FormEvent, useEffect, useState } from 'react';

interface Row {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    status: string;
    is_featured: boolean;
    is_own_submission: boolean;
    published_at: string | null;
    updated_at: string | null;
}

interface Props {
    products: { data: Row[]; links: PaginationLink[]; total: number; from: number | null; to: number | null };
    filters: { q: string; status: string };
    statuses: string[];
    can: { create: boolean; update: boolean; feature: boolean; merge: boolean; moderate: boolean };
}

type Action = 'approve' | 'reject' | 'suspend' | 'unsuspend' | 'feature' | 'unfeature' | 'merge';

const dialogs: Record<Action, { title: (n: string) => string; description?: string; confirm: string; destructive?: boolean; reason?: string }> = {
    approve: { title: (n) => `Approve "${n}"?`, description: 'It will be published and indexed for search.', confirm: 'Approve' },
    reject: { title: (n) => `Reject "${n}"?`, description: 'The reason is recorded in the audit log.', confirm: 'Reject', destructive: true, reason: 'Reason for rejection' },
    suspend: { title: (n) => `Suspend "${n}"?`, description: 'It will be removed from the directory and search until unsuspended.', confirm: 'Suspend', destructive: true, reason: 'Reason for suspension' },
    unsuspend: { title: (n) => `Unsuspend "${n}"?`, description: 'It will be published again.', confirm: 'Unsuspend' },
    feature: { title: (n) => `Feature "${n}"?`, description: 'It will appear in the featured section of the home page.', confirm: 'Feature' },
    unfeature: { title: (n) => `Remove "${n}" from featured?`, confirm: 'Remove from featured' },
    merge: { title: (n) => `Merge "${n}" into another product?`, description: 'This product is removed; its tags, categories, features, images and links move to the product you keep, and its URL redirects there.', confirm: 'Merge', destructive: true },
};

export default function Index({ products, filters, statuses, can }: Props) {
    const { toast } = useToast();
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const [loading, setLoading] = useState(false);
    const [pending, setPending] = useState<{ action: Action; row: Row } | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [keepSlug, setKeepSlug] = useState('');
    const [keep, setKeep] = useState<{ name: string; slug: string; status: string } | null | 'loading'>(null);

    useEffect(() => {
        const start = router.on('start', () => setLoading(true));
        const finish = router.on('finish', () => setLoading(false));
        return () => {
            start();
            finish();
        };
    }, []);

    // Merge dialog: resolve the typed slug to the product that would be kept.
    useEffect(() => {
        const slug = keepSlug.trim();
        if (pending?.action !== 'merge' || slug === '') {
            setKeep(null);
            return;
        }
        setKeep('loading');
        const ctrl = new AbortController();
        const t = setTimeout(() => {
            fetch(`/admin/products/lookup?slug=${encodeURIComponent(slug)}`, { signal: ctrl.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : Promise.reject(new Error('lookup failed'))))
                .then((d: { product: { name: string; slug: string; status: string } | null }) => setKeep(d.product))
                .catch((e) => {
                    if (e.name !== 'AbortError') setKeep(null);
                });
        }, 300);
        return () => {
            clearTimeout(t);
            ctrl.abort();
        };
    }, [keepSlug, pending]);

    const mergeBlock = (() => {
        if (pending?.action !== 'merge') return undefined;
        if (keepSlug.trim() === '') return 'Enter the slug of the product to keep.';
        if (keep === 'loading') return 'Looking up product...';
        if (keep === null) return 'No product with that slug.';
        if (keep.slug === pending.row.slug) return 'A product cannot be merged into itself.';
        if (pending.row.status === 'published' && keep.status !== 'published') return `"${keep.name}" is ${keep.status}; a published product can only be merged into a published one.`;
        return undefined;
    })();

    const search = (e?: FormEvent) => {
        e?.preventDefault();
        router.get('/admin/products', { q: q || undefined, status: status || undefined }, { preserveState: true, replace: true });
    };

    const open = (action: Action, row: Row) => {
        setError(undefined);
        setKeepSlug('');
        setPending({ action, row });
    };

    const run = (reason: string) => {
        if (!pending) return;
        const { action, row } = pending;
        const url = `/admin/products/${row.id}/${action === 'unfeature' ? 'feature' : action}`;
        const opts = {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setPending(null),
            onError: (errs: Record<string, string>) => {
                const message = errs.reason ?? errs.status ?? errs.keep_slug ?? Object.values(errs)[0];
                setError(message);
                toast({ title: 'Action failed', description: message, variant: 'destructive' });
            },
        };
        if (action === 'unfeature') router.delete(url, opts);
        else if (action === 'merge') router.post(url, { keep_slug: keepSlug.trim() }, opts);
        else router.post(url, action === 'reject' || action === 'suspend' ? { reason } : {}, opts);
    };

    const cfg = pending ? dialogs[pending.action] : null;
    const rows = products.data;

    return (
        <AdminLayout>
            <Head title="Products" />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Products</h1>
                {can.create && (
                    <Button asChild>
                        <Link href="/admin/products/create">
                            <Plus className="h-4 w-4" aria-hidden="true" /> New product
                        </Link>
                    </Button>
                )}
            </div>

            <form onSubmit={search} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                <div className="min-w-48 flex-1">
                    <Label htmlFor="q">Search</Label>
                    <Input id="q" type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Name or slug" maxLength={100} />
                </div>
                <div className="w-44">
                    <Label htmlFor="status">Status</Label>
                    <NativeSelect id="status" value={status} onChange={(e) => setStatus(e.target.value)}>
                        <option value="">All statuses</option>
                        {statuses.map((s) => (
                            <option key={s} value={s}>{s}</option>
                        ))}
                    </NativeSelect>
                </div>
                <Button type="submit" variant="secondary">Filter</Button>
            </form>

            <div aria-busy={loading} className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
                {loading && rows.length === 0 ? (
                    <div className="space-y-2" role="status" aria-label="Loading products">
                        {[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-12 w-full" />)}
                    </div>
                ) : rows.length === 0 ? (
                    <EmptyState icon={<PackageSearch className="h-6 w-6" aria-hidden="true" />} title="No products found" description="Try a different search or status filter." />
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-border">
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">Products</caption>
                            <thead className="bg-muted text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th scope="col" className="px-4 py-2">Product</th>
                                    <th scope="col" className="px-4 py-2">Status</th>
                                    <th scope="col" className="hidden px-4 py-2 md:table-cell">Updated</th>
                                    <th scope="col" className="px-4 py-2 text-right"><span className="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {rows.map((r) => (
                                    <tr key={r.id}>
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {r.name} {r.is_featured && <span className="ml-1 rounded bg-primary-soft px-1.5 text-xs text-primary">Featured</span>}
                                            </div>
                                            <div className="text-xs text-muted-foreground">/{r.slug}</div>
                                        </td>
                                        <td className="px-4 py-3"><StatusBadge status={r.status} /></td>
                                        <td className="hidden px-4 py-3 text-muted-foreground md:table-cell">
                                            {r.updated_at ? new Date(r.updated_at).toLocaleDateString() : ''}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" aria-label={`Actions for ${r.name}`}>
                                                        <MoreHorizontal className="h-4 w-4" aria-hidden="true" />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    {can.update && (
                                                        <DropdownMenuItem onSelect={() => router.visit(`/admin/products/${r.id}/edit`)}>Edit</DropdownMenuItem>
                                                    )}
                                                    {r.status === 'published' && (
                                                        <DropdownMenuItem onSelect={() => window.open(`/products/${r.slug}`, '_blank', 'noopener')}>View public page</DropdownMenuItem>
                                                    )}
                                                    {can.moderate && !r.is_own_submission && (r.status === 'pending' || r.status === 'draft') && (
                                                        <DropdownMenuItem onSelect={() => open('approve', r)}>Approve</DropdownMenuItem>
                                                    )}
                                                    {can.moderate && !r.is_own_submission && r.status === 'pending' && (
                                                        <DropdownMenuItem onSelect={() => open('reject', r)}>Reject...</DropdownMenuItem>
                                                    )}
                                                    {can.moderate && r.status === 'published' && (
                                                        <DropdownMenuItem onSelect={() => open('suspend', r)}>Suspend...</DropdownMenuItem>
                                                    )}
                                                    {can.moderate && r.status === 'suspended' && (
                                                        <DropdownMenuItem onSelect={() => open('unsuspend', r)}>Unsuspend</DropdownMenuItem>
                                                    )}
                                                    {can.feature && r.status === 'published' && !r.is_featured && (
                                                        <DropdownMenuItem onSelect={() => open('feature', r)}>Feature</DropdownMenuItem>
                                                    )}
                                                    {can.feature && r.is_featured && (
                                                        <DropdownMenuItem onSelect={() => open('unfeature', r)}>Remove from featured</DropdownMenuItem>
                                                    )}
                                                    {can.merge && <DropdownMenuItem onSelect={() => open('merge', r)}>Merge into...</DropdownMenuItem>}
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <p className="mt-3 text-sm text-muted-foreground" aria-live="polite">
                {products.total > 0 ? `Showing ${products.from}-${products.to} of ${products.total}` : ''}
            </p>
            <Pagination links={products.links} className="mt-4" />

            {pending && cfg && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setPending(null)}
                    title={cfg.title(pending.row.name)}
                    description={cfg.description}
                    confirmLabel={cfg.confirm}
                    destructive={cfg.destructive}
                    reasonLabel={cfg.reason}
                    processing={processing}
                    confirmDisabled={pending.action === 'merge' && mergeBlock !== undefined}
                    error={error}
                    onConfirm={(reason) => {
                        if (pending.action === 'merge' && keepSlug.trim() === '') {
                            setError('Enter the slug of the product to keep.');
                            return;
                        }
                        run(reason);
                    }}
                >
                    {pending.action === 'merge' && (
                        <div className="mb-2">
                            <Label htmlFor="keep_slug">Slug of the product to keep</Label>
                            <Input id="keep_slug" value={keepSlug} onChange={(e) => setKeepSlug(e.target.value)} placeholder="e.g. the-original-product" aria-invalid={!!error} aria-describedby="keep-preview" />
                            <p id="keep-preview" aria-live="polite" className={`mt-1 text-sm ${mergeBlock && keep !== 'loading' && keepSlug.trim() ? 'text-destructive' : 'text-muted-foreground'}`}>
                                {keep && keep !== 'loading' && !mergeBlock ? `Will keep: ${keep.name} (${keep.status})` : keepSlug.trim() ? mergeBlock : ''}
                            </p>
                        </div>
                    )}
                </ConfirmDialog>
            )}
        </AdminLayout>
    );
}
