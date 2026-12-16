import { MarkdownContent } from '@/Components/content/MarkdownContent';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, Globe } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface PageData {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    content: string;
    status: string;
    meta_title: string;
    meta_description: string;
    meta_keywords: string;
    canonical_url: string;
    og_image_url: string;
    noindex: boolean;
    show_in_nav: boolean;
    show_in_footer: boolean;
    footer_group: string;
    sort_order: number;
    public_url: string;
}

interface Props {
    page: PageData | null;
    footer_groups: string[];
}

function slugify(input: string): string {
    return input
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 140);
}

export default function Form({ page, footer_groups }: Props) {
    const isEdit = page !== null;
    const [preview, setPreview] = useState(false);

    const form = useForm({
        title: page?.title ?? '',
        slug: page?.slug ?? '',
        excerpt: page?.excerpt ?? '',
        content: page?.content ?? '',
        status: page?.status ?? 'published',
        meta_title: page?.meta_title ?? '',
        meta_description: page?.meta_description ?? '',
        meta_keywords: page?.meta_keywords ?? '',
        canonical_url: page?.canonical_url ?? '',
        og_image_url: page?.og_image_url ?? '',
        noindex: page?.noindex ?? false,
        show_in_nav: page?.show_in_nav ?? false,
        show_in_footer: page?.show_in_footer ?? true,
        footer_group: page?.footer_group ?? 'Company',
        sort_order: page?.sort_order ?? 0,
    });

    const onTitleChange = (val: string) => {
        form.setData('title', val);
        if (!isEdit && (!form.data.slug || form.data.slug === slugify(form.data.title))) {
            form.setData('slug', slugify(val));
        }
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            form.put(`/admin/pages/${page.id}`);
        } else {
            form.post('/admin/pages');
        }
    };

    const serpTitle = form.data.meta_title || form.data.title || 'Page Title';
    const serpDesc = form.data.meta_description || form.data.excerpt || 'Add a compelling meta description to improve click-through rate in Google search results.';
    const serpPath = ['about', 'privacy', 'terms'].includes(form.data.slug)
        ? `/${form.data.slug}`
        : `/p/${form.data.slug || 'your-page-slug'}`;

    return (
        <AdminLayout>
            <Head title={isEdit ? `Edit Page: ${page.title}` : 'Create Page — Admin'} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{isEdit ? 'Edit page' : 'Create new page'}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Use slug <code className="rounded bg-muted px-1">about</code>,{' '}
                        <code className="rounded bg-muted px-1">privacy</code>, or{' '}
                        <code className="rounded bg-muted px-1">terms</code> to customize built-in pages, or any slug for{' '}
                        <code className="rounded bg-muted px-1">/p/your-slug</code>.
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <Link href="/admin/pages">Back to pages</Link>
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-12">
                <div className="space-y-6 lg:col-span-8">
                    <Card className="p-6 space-y-4">
                        <div>
                            <Label htmlFor="title">Page title</Label>
                            <Input
                                id="title"
                                value={form.data.title}
                                onChange={(e) => onTitleChange(e.target.value)}
                                required
                            />
                            <FieldError message={form.errors.title} />
                        </div>

                        <div>
                            <Label htmlFor="slug">URL slug</Label>
                            <Input
                                id="slug"
                                value={form.data.slug}
                                onChange={(e) => form.setData('slug', slugify(e.target.value))}
                                placeholder="e.g. pricing, about, enterprise"
                                required
                            />
                            <p className="mt-1 text-xs text-muted-foreground">Public URL: {serpPath}</p>
                            <FieldError message={form.errors.slug} />
                        </div>

                        <div>
                            <Label htmlFor="excerpt">Short subtitle / excerpt (optional)</Label>
                            <Textarea
                                id="excerpt"
                                rows={2}
                                value={form.data.excerpt}
                                onChange={(e) => form.setData('excerpt', e.target.value)}
                            />
                            <FieldError message={form.errors.excerpt} />
                        </div>

                        <div>
                            <div className="mb-1.5 flex items-center justify-between">
                                <Label htmlFor="content" className="mb-0">
                                    Content (Markdown supported)
                                </Label>
                                <button
                                    type="button"
                                    onClick={() => setPreview((v) => !v)}
                                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                >
                                    <Eye className="h-3.5 w-3.5" />
                                    {preview ? 'Edit Markdown' : 'Preview'}
                                </button>
                            </div>
                            {preview ? (
                                <div className="min-h-[320px] rounded-lg border border-border bg-background p-5">
                                    <MarkdownContent content={form.data.content || '_Nothing to preview yet._'} />
                                </div>
                            ) : (
                                <Textarea
                                    id="content"
                                    rows={16}
                                    value={form.data.content}
                                    onChange={(e) => form.setData('content', e.target.value)}
                                    placeholder="## Heading&#10;&#10;Write your page content here..."
                                    required
                                />
                            )}
                            <FieldError message={form.errors.content} />
                        </div>
                    </Card>

                    <Card className="p-6 space-y-4">
                        <div className="flex items-center gap-2">
                            <Globe className="h-4 w-4 text-primary" />
                            <h2 className="text-base font-semibold">SEO &amp; Search Appearance</h2>
                        </div>

                        <div className="rounded-lg border border-border bg-muted/30 p-4">
                            <p className="text-xs text-muted-foreground">{serpPath}</p>
                            <p className="mt-0.5 text-base font-medium text-blue-700 dark:text-blue-400">{serpTitle}</p>
                            <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">{serpDesc}</p>
                        </div>

                        <div>
                            <div className="flex items-center justify-between">
                                <Label htmlFor="meta_title">Meta title</Label>
                                <span className="text-xs text-muted-foreground">{form.data.meta_title.length}/60</span>
                            </div>
                            <Input
                                id="meta_title"
                                value={form.data.meta_title}
                                onChange={(e) => form.setData('meta_title', e.target.value)}
                                placeholder="Defaults to page title"
                                maxLength={160}
                            />
                            <FieldError message={form.errors.meta_title} />
                        </div>

                        <div>
                            <div className="flex items-center justify-between">
                                <Label htmlFor="meta_description">Meta description</Label>
                                <span className="text-xs text-muted-foreground">{form.data.meta_description.length}/160</span>
                            </div>
                            <Textarea
                                id="meta_description"
                                rows={3}
                                value={form.data.meta_description}
                                onChange={(e) => form.setData('meta_description', e.target.value)}
                                placeholder="120–160 character summary for Google search snippets"
                                maxLength={320}
                            />
                            <FieldError message={form.errors.meta_description} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="meta_keywords">Meta keywords (comma-separated)</Label>
                                <Input
                                    id="meta_keywords"
                                    value={form.data.meta_keywords}
                                    onChange={(e) => form.setData('meta_keywords', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="canonical_url">Canonical URL (optional)</Label>
                                <Input
                                    id="canonical_url"
                                    type="url"
                                    value={form.data.canonical_url}
                                    onChange={(e) => form.setData('canonical_url', e.target.value)}
                                    placeholder="https://..."
                                />
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="og_image_url">OpenGraph / Social Share Image URL (optional)</Label>
                            <Input
                                id="og_image_url"
                                type="url"
                                value={form.data.og_image_url}
                                onChange={(e) => form.setData('og_image_url', e.target.value)}
                                placeholder="https://..."
                            />
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.noindex}
                                onChange={(e) => form.setData('noindex', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Hide from search engines (noindex, exclude from sitemap)</span>
                        </label>
                    </Card>
                </div>

                <div className="space-y-6 lg:col-span-4">
                    <Card className="p-6 space-y-4">
                        <h2 className="text-base font-semibold">Publishing &amp; Navigation</h2>

                        <div>
                            <Label htmlFor="status">Status</Label>
                            <NativeSelect
                                id="status"
                                value={form.data.status}
                                onChange={(e) => form.setData('status', e.target.value)}
                            >
                                <option value="published">Published</option>
                                <option value="draft">Draft</option>
                            </NativeSelect>
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.show_in_nav}
                                onChange={(e) => form.setData('show_in_nav', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Show link in top navigation bar</span>
                        </label>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.show_in_footer}
                                onChange={(e) => form.setData('show_in_footer', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Show link in site footer</span>
                        </label>

                        {form.data.show_in_footer && (
                            <div>
                                <Label htmlFor="footer_group">Footer column</Label>
                                <NativeSelect
                                    id="footer_group"
                                    value={form.data.footer_group}
                                    onChange={(e) => form.setData('footer_group', e.target.value)}
                                >
                                    {footer_groups.map((g) => (
                                        <option key={g} value={g}>
                                            {g}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        )}

                        <div>
                            <Label htmlFor="sort_order">Sort order</Label>
                            <Input
                                id="sort_order"
                                type="number"
                                min={0}
                                value={form.data.sort_order}
                                onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                            />
                        </div>

                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {form.processing ? 'Saving...' : isEdit ? 'Save page' : 'Create page'}
                        </Button>
                    </Card>
                </div>
            </form>
        </AdminLayout>
    );
}
