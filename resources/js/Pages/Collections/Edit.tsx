import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface CollectionItem {
    id: number;
    name: string;
    slug: string;
    tagline: string | null;
    position: number;
}

interface Props {
    collection: {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        is_public: boolean;
    };
    items: CollectionItem[];
    available_products: { id: number; name: string; slug: string }[];
}

export default function CollectionEdit({ collection, items: initialItems, available_products }: Props) {
    const form = useForm({
        name: collection.name,
        description: collection.description ?? '',
        is_public: collection.is_public,
    });
    const [items, setItems] = useState(initialItems);
    const [selectedProductId, setSelectedProductId] = useState(available_products[0] ? String(available_products[0].id) : '');

    const saveMeta = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/collections/${collection.slug}`);
    };

    const addProduct = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedProductId) return;
        router.post(
            `/collections/${collection.slug}/products`,
            { product_id: Number(selectedProductId) },
            { preserveScroll: true },
        );
    };

    const move = (index: number, delta: -1 | 1) => {
        const target = index + delta;
        if (target < 0 || target >= items.length) return;
        const next = [...items];
        [next[index], next[target]] = [next[target], next[index]];
        setItems(next);
        router.put(
            `/collections/${collection.slug}/reorder`,
            { product_ids: next.map((i) => i.id) },
            { preserveScroll: true },
        );
    };

    const remove = (productId: number) => {
        router.delete(`/collections/${collection.slug}/products/${productId}`, { preserveScroll: true });
    };

    return (
        <DashboardLayout>
            <Head title={`Edit ${collection.name}`} />
            <AdminFlash />
            <div className="mb-6 flex items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Edit collection</h1>
                <div className="flex gap-2">
                    <Button asChild variant="secondary">
                        <Link href={`/collections/${collection.slug}`}>View collection</Link>
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => router.delete(`/collections/${collection.slug}`)}
                        className="text-destructive"
                    >
                        Delete
                    </Button>
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="p-6">
                    <h2 className="mb-4 text-lg font-semibold">Details</h2>
                    <form onSubmit={saveMeta} className="space-y-4">
                        <div>
                            <Label htmlFor="name">Collection name</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                maxLength={120}
                                required
                                aria-invalid={!!form.errors.name}
                            />
                            <FieldError message={form.errors.name} />
                        </div>
                        <div>
                            <Label htmlFor="description">Description</Label>
                            <Textarea
                                id="description"
                                rows={3}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                                maxLength={1000}
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <input
                                id="is_public"
                                type="checkbox"
                                className="h-4 w-4 rounded border-border"
                                checked={form.data.is_public}
                                onChange={(e) => form.setData('is_public', e.target.checked)}
                            />
                            <Label htmlFor="is_public" className="mb-0">
                                Public collection
                            </Label>
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Save details
                        </Button>
                    </form>
                </Card>

                <Card className="p-6">
                    <h2 className="mb-4 text-lg font-semibold">Products ({items.length})</h2>
                    {available_products.length > 0 && (
                        <form onSubmit={addProduct} className="mb-4 flex gap-2">
                            <NativeSelect
                                aria-label="Choose a product to add"
                                value={selectedProductId}
                                onChange={(e) => setSelectedProductId(e.target.value)}
                                className="flex-1"
                            >
                                {available_products.map((p) => (
                                    <option key={p.id} value={String(p.id)}>
                                        {p.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Button type="submit" size="sm">
                                Add
                            </Button>
                        </form>
                    )}

                    {items.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No products in this collection yet.</p>
                    ) : (
                        <ol className="space-y-2">
                            {items.map((item, i) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2 text-sm"
                                >
                                    <span className="truncate font-medium">
                                        {i + 1}. {item.name}
                                    </span>
                                    <div className="flex shrink-0 items-center gap-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            disabled={i === 0}
                                            aria-label={`Move ${item.name} up`}
                                            onClick={() => move(i, -1)}
                                        >
                                            <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            disabled={i === items.length - 1}
                                            aria-label={`Move ${item.name} down`}
                                            onClick={() => move(i, 1)}
                                        >
                                            <ArrowDown className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            aria-label={`Remove ${item.name}`}
                                            onClick={() => remove(item.id)}
                                        >
                                            <Trash2 className="h-3.5 w-3.5 text-destructive" aria-hidden="true" />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                </Card>
            </div>
        </DashboardLayout>
    );
}
