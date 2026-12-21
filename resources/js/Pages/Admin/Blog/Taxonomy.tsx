import { BlogHeader } from '@/Components/blog/BlogAdmin';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

interface Item {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    posts_count: number;
}
type Type = 'category' | 'tag';

export default function Taxonomy({ categories, tags }: { categories: Item[]; tags: Item[] }) {
    return (
        <AdminLayout>
            <Head title="Blog categories and tags" />
            <BlogHeader title="Categories and tags" description="Renaming one changes it on all its articles." />
            <div className="grid gap-6 lg:grid-cols-2">
                <Section type="category" title="Categories" items={categories} />
                <Section type="tag" title="Tags" items={tags} />
            </div>
        </AdminLayout>
    );
}

function Section({ type, title, items }: { type: Type; title: string; items: Item[] }) {
    const [editing, setEditing] = useState<number | null>(null);
    const remove = (i: Item) => {
        if (window.confirm(`Delete "${i.name}"? Its articles stay.`)) router.delete(`/admin/blog/taxonomy/${type}/${i.id}`, { preserveScroll: true });
    };

    return (
        <Card className="h-fit p-5">
            <h2 className="mb-3 font-semibold">{title}</h2>
            <Editor type={type} />
            <ul className="mt-4 divide-y divide-border">
                {items.map((i) => (
                    <li key={i.id} className="py-2.5 text-sm">
                        {editing === i.id ? (
                            <Editor type={type} item={i} onDone={() => setEditing(null)} />
                        ) : (
                            <div className="flex items-center justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="truncate font-medium">{i.name}</p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {i.posts_count} {i.posts_count === 1 ? 'article' : 'articles'}
                                        {i.description && ` · ${i.description}`}
                                    </p>
                                </div>
                                <div className="flex shrink-0">
                                    <Button size="sm" variant="ghost" onClick={() => setEditing(i.id)}>
                                        Edit
                                    </Button>
                                    <Button size="sm" variant="ghost" className="text-destructive" onClick={() => remove(i)}>
                                        Delete
                                    </Button>
                                </div>
                            </div>
                        )}
                    </li>
                ))}
                {items.length === 0 && <li className="py-6 text-center text-sm text-muted-foreground">None yet. They are also added when an article uses them.</li>}
            </ul>
        </Card>
    );
}

function Editor({ type, item, onDone }: { type: Type; item?: Item; onDone?: () => void }) {
    const form = useForm({ name: item?.name ?? '', slug: item?.slug ?? '', description: item?.description ?? '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (!item) form.reset();
                onDone?.();
            },
        };
        if (item) form.put(`/admin/blog/taxonomy/${type}/${item.id}`, options);
        else form.post(`/admin/blog/taxonomy/${type}`, options);
    };

    return (
        <form onSubmit={submit} className="space-y-2">
            <div className="flex flex-wrap gap-2 sm:flex-nowrap">
                <Input aria-label="Name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder={`New ${type}`} />
                {item && <Input aria-label="URL slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />}
                <Button type="submit" disabled={form.processing}>
                    {item ? 'Save' : 'Add'}
                </Button>
                {item && (
                    <Button variant="ghost" onClick={onDone}>
                        Cancel
                    </Button>
                )}
            </div>
            {type === 'category' && (item || form.data.name) && (
                <Input
                    aria-label="Description"
                    maxLength={320}
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    placeholder="Description for search engines (optional)"
                />
            )}
            <FieldError message={form.errors.name ?? form.errors.slug ?? form.errors.description} />
        </form>
    );
}
