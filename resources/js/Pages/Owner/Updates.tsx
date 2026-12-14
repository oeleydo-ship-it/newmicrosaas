import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { formatDate } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/react';
import { Megaphone, Trash2 } from 'lucide-react';
import { FormEvent } from 'react';

interface UpdateItem {
    id: number;
    title: string;
    body: string;
    version: string | null;
    published_at: string | null;
    product: { id: number; name: string; slug: string };
}

interface Props {
    products: { id: number; name: string; slug: string }[];
    updates: UpdateItem[];
}

export default function Updates({ products, updates }: Props) {
    const form = useForm({
        product_id: products[0] ? String(products[0].id) : '',
        title: '',
        version: '',
        body: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!form.data.product_id) return;
        form.post(`/owner/products/${form.data.product_id}/updates`, {
            preserveScroll: true,
            onSuccess: () => form.reset('title', 'version', 'body'),
        });
    };

    return (
        <OwnerLayout>
            <Head title="Product Updates" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Product Updates & Changelog</h1>

            {products.length > 0 && (
                <Card className="mb-8 p-6">
                    <h2 className="mb-4 text-lg font-semibold">Post a new update</h2>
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
                                <Label htmlFor="version">Version (optional)</Label>
                                <Input
                                    id="version"
                                    placeholder="e.g. v2.1"
                                    value={form.data.version}
                                    onChange={(e) => form.setData('version', e.target.value)}
                                    maxLength={40}
                                />
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="title">Title</Label>
                            <Input
                                id="title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                maxLength={160}
                                required
                            />
                            <FieldError message={form.errors.title} />
                        </div>
                        <div>
                            <Label htmlFor="body">Details</Label>
                            <Textarea
                                id="body"
                                rows={4}
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                                maxLength={5000}
                                required
                            />
                            <FieldError message={form.errors.body} />
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Publish update
                        </Button>
                    </form>
                </Card>
            )}

            {updates.length === 0 ? (
                <EmptyState
                    icon={<Megaphone className="h-6 w-6" aria-hidden="true" />}
                    title="No updates posted yet"
                    description="Share new releases, features and milestones with users discovering your product."
                />
            ) : (
                <ul className="space-y-3">
                    {updates.map((u) => (
                        <li key={u.id} className="rounded-lg border border-border bg-surface p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">{u.title}</span>
                                    {u.version && <Badge variant="default">{u.version}</Badge>}
                                    <span className="text-xs text-muted-foreground">
                                        {u.product.name} · {formatDate(u.published_at)}
                                    </span>
                                </div>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Delete ${u.title}`}
                                    onClick={() => router.delete(`/owner/updates/${u.id}`, { preserveScroll: true })}
                                >
                                    <Trash2 className="h-4 w-4 text-destructive" aria-hidden="true" />
                                </Button>
                            </div>
                            <p className="mt-2 whitespace-pre-line text-sm">{u.body}</p>
                        </li>
                    ))}
                </ul>
            )}
        </OwnerLayout>
    );
}
