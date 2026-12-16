import { MarkdownContent } from '@/Components/content/MarkdownContent';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import axios from 'axios';
import { CheckCircle2, Circle, Eye, Globe, ImagePlus, Loader2, Plus, Trash2, Upload, X } from 'lucide-react';
import { ChangeEvent, FormEvent, useMemo, useRef, useState } from 'react';

interface FaqItem {
    question: string;
    answer: string;
}

interface PostData {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    content: string;
    cover_image_url: string;
    category: string;
    tags: string;
    status: string;
    is_featured: boolean;
    published_at: string;
    meta_title: string;
    meta_description: string;
    focus_keyword: string;
    secondary_keywords: string;
    canonical_url: string;
    og_image_url: string;
    noindex: boolean;
    faq_schema: FaqItem[];
}

interface Props {
    post: PostData | null;
    categories: string[];
}

function slugify(input: string): string {
    return input
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 150);
}

export default function Form({ post, categories }: Props) {
    const isEdit = post !== null;
    const [preview, setPreview] = useState(false);
    const [uploadingCover, setUploadingCover] = useState(false);
    const [uploadingBody, setUploadingBody] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const coverInputRef = useRef<HTMLInputElement>(null);
    const bodyInputRef = useRef<HTMLInputElement>(null);

    const form = useForm({
        title: post?.title ?? '',
        slug: post?.slug ?? '',
        excerpt: post?.excerpt ?? '',
        content: post?.content ?? '',
        cover_image_url: post?.cover_image_url ?? '',
        category: post?.category ?? '',
        tags: post?.tags ?? '',
        status: post?.status ?? 'draft',
        is_featured: post?.is_featured ?? false,
        published_at: post?.published_at ?? '',
        meta_title: post?.meta_title ?? '',
        meta_description: post?.meta_description ?? '',
        focus_keyword: post?.focus_keyword ?? '',
        secondary_keywords: post?.secondary_keywords ?? '',
        canonical_url: post?.canonical_url ?? '',
        og_image_url: post?.og_image_url ?? '',
        noindex: post?.noindex ?? false,
        faq_schema: (post?.faq_schema ?? []) as FaqItem[],
    });

    const onTitleChange = (val: string) => {
        form.setData('title', val);
        if (!isEdit && (!form.data.slug || form.data.slug === slugify(form.data.title))) {
            form.setData('slug', slugify(val));
        }
    };

    // Live client-side SEO audit mirroring SeoAnalyzer.php
    const seo = useMemo(() => {
        const metaTitle = (form.data.meta_title || form.data.title).trim();
        const metaDesc = (form.data.meta_description || form.data.excerpt).trim();
        const kw = form.data.focus_keyword.trim().toLowerCase();
        const kwSlug = kw.replace(/[^a-z0-9\s-]+/g, '').replace(/\s+/g, '-');
        const words = form.data.content.trim() ? form.data.content.trim().split(/\s+/).length : 0;

        const checks = [
            { label: `Meta title length (${metaTitle.length}/60)`, pass: metaTitle.length >= 35 && metaTitle.length <= 65 },
            { label: `Meta description (${metaDesc.length}/160)`, pass: metaDesc.length >= 110 && metaDesc.length <= 165 },
            { label: 'Focus keyword set', pass: kw.length > 0 },
            { label: 'Keyword in title / meta title', pass: kw.length > 0 && (form.data.title.toLowerCase().includes(kw) || metaTitle.toLowerCase().includes(kw)) },
            { label: 'Keyword in URL slug', pass: kwSlug.length > 0 && form.data.slug.toLowerCase().includes(kwSlug) },
            { label: 'Keyword in intro / excerpt', pass: kw.length > 0 && `${form.data.excerpt} ${form.data.content.slice(0, 500)}`.toLowerCase().includes(kw) },
            { label: `Word count (${words} words; 500+ ideal)`, pass: words >= 500 },
            { label: 'H2/H3 Markdown headings', pass: /^#{2,3}\s+.+/m.test(form.data.content) },
            { label: 'Internal links (/products/ or /categories/)', pass: /\/(products|categories|launches|blog)/i.test(form.data.content) },
            { label: 'Cover/OG image or 2+ FAQ items', pass: !!(form.data.cover_image_url || form.data.og_image_url || form.data.faq_schema.length >= 2) },
        ];
        const passed = checks.filter((c) => c.pass).length;
        return { score: Math.round((passed / checks.length) * 100), checks, words };
    }, [form.data]);

    const addFaq = () => {
        form.setData('faq_schema', [...form.data.faq_schema, { question: '', answer: '' }]);
    };

    const updateFaq = (idx: number, field: 'question' | 'answer', val: string) => {
        const next = form.data.faq_schema.map((item, i) => (i === idx ? { ...item, [field]: val } : item));
        form.setData('faq_schema', next);
    };

    const removeFaq = (idx: number) => {
        form.setData('faq_schema', form.data.faq_schema.filter((_, i) => i !== idx));
    };

    const uploadBlogImage = async (file: File, target: 'cover' | 'body') => {
        setUploadError(null);
        if (target === 'cover') setUploadingCover(true);
        else setUploadingBody(true);

        const fd = new FormData();
        fd.append('file', file);

        try {
            const res = await axios.post<{ url: string }>('/admin/blog/upload-image', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            const url = res.data.url;
            if (target === 'cover') {
                form.setData((prev) => ({
                    ...prev,
                    cover_image_url: url,
                    og_image_url: prev.og_image_url || url,
                }));
            } else {
                const alt = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim() || 'Article image';
                const snippet = `\n\n![${alt}](${url})\n\n`;
                form.setData('content', (form.data.content || '').trimEnd() + snippet);
            }
        } catch (err: unknown) {
            const msg =
                (err as { response?: { data?: { message?: string; errors?: { file?: string[] } } } })?.response?.data?.errors?.file?.[0] ||
                (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
                'Image upload failed. Try a PNG, JPEG, WebP, GIF, or SVG file.';
            setUploadError(msg);
        } finally {
            if (target === 'cover') {
                setUploadingCover(false);
                if (coverInputRef.current) coverInputRef.current.value = '';
            } else {
                setUploadingBody(false);
                if (bodyInputRef.current) bodyInputRef.current.value = '';
            }
        }
    };

    const onCoverFile = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) void uploadBlogImage(file, 'cover');
    };

    const onBodyFile = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) void uploadBlogImage(file, 'body');
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            form.put(`/admin/blog/${post.id}`);
        } else {
            form.post('/admin/blog');
        }
    };

    return (
        <AdminLayout>
            <Head title={isEdit ? `Edit Post: ${post.title}` : 'New Blog Post — Admin'} />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{isEdit ? 'Edit blog post' : 'Write blog post'}</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Optimize your article with live SEO scoring, Google snippet preview, and FAQ structured data.
                    </p>
                </div>
                <Button asChild variant="secondary">
                    <Link href="/admin/blog">Back to blog</Link>
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-12">
                <div className="space-y-6 lg:col-span-8">
                    <Card className="p-6 space-y-4">
                        <div>
                            <Label htmlFor="title">Article title</Label>
                            <Input id="title" value={form.data.title} onChange={(e) => onTitleChange(e.target.value)} required />
                            <FieldError message={form.errors.title} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="slug">URL slug</Label>
                                <Input
                                    id="slug"
                                    value={form.data.slug}
                                    onChange={(e) => form.setData('slug', slugify(e.target.value))}
                                    required
                                />
                                <p className="mt-1 text-xs text-muted-foreground">/blog/{form.data.slug || 'post-slug'}</p>
                                <FieldError message={form.errors.slug} />
                            </div>
                            <div>
                                <Label htmlFor="category">Category</Label>
                                <Input
                                    id="category"
                                    list="blog-categories"
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                    placeholder="e.g. AI Tools, Guides"
                                />
                                <datalist id="blog-categories">
                                    {categories.map((c) => (
                                        <option key={c} value={c} />
                                    ))}
                                </datalist>
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="excerpt">Excerpt / summary</Label>
                            <Textarea
                                id="excerpt"
                                rows={2}
                                value={form.data.excerpt}
                                onChange={(e) => form.setData('excerpt', e.target.value)}
                            />
                            <FieldError message={form.errors.excerpt} />
                        </div>

                        <div>
                            <div className="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                <Label htmlFor="content" className="mb-0">
                                    Article body (Markdown) · {seo.words} words
                                </Label>
                                <div className="flex items-center gap-3">
                                    <input
                                        ref={bodyInputRef}
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                        className="hidden"
                                        onChange={onBodyFile}
                                    />
                                    <button
                                        type="button"
                                        disabled={uploadingBody}
                                        onClick={() => bodyInputRef.current?.click()}
                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline disabled:opacity-60"
                                    >
                                        {uploadingBody ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <ImagePlus className="h-3.5 w-3.5" />}
                                        {uploadingBody ? 'Uploading image...' : 'Insert image'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setPreview((v) => !v)}
                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                    >
                                        <Eye className="h-3.5 w-3.5" />
                                        {preview ? 'Edit Markdown' : 'Preview'}
                                    </button>
                                </div>
                            </div>
                            {preview ? (
                                <div className="min-h-[360px] rounded-lg border border-border bg-background p-5">
                                    <MarkdownContent content={form.data.content || '_Nothing to preview yet._'} />
                                </div>
                            ) : (
                                <Textarea
                                    id="content"
                                    rows={18}
                                    value={form.data.content}
                                    onChange={(e) => form.setData('content', e.target.value)}
                                    required
                                />
                            )}
                            <FieldError message={form.errors.content} />
                        </div>

                        <div className="space-y-3 rounded-lg border border-border bg-muted/20 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <Label htmlFor="cover_image_url" className="mb-0">
                                        Cover / Featured image
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        Upload PNG, JPEG, WebP, GIF, or SVG (up to 20 MB), or paste an image URL below.
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <input
                                        ref={coverInputRef}
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                        className="hidden"
                                        onChange={onCoverFile}
                                    />
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        disabled={uploadingCover}
                                        onClick={() => coverInputRef.current?.click()}
                                    >
                                        {uploadingCover ? (
                                            <>
                                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                Uploading image...
                                            </>
                                        ) : (
                                            <>
                                                <Upload className="mr-1.5 h-3.5 w-3.5" />
                                                {form.data.cover_image_url ? 'Replace image' : 'Upload image'}
                                            </>
                                        )}
                                    </Button>
                                    {form.data.cover_image_url && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => form.setData('cover_image_url', '')}
                                            aria-label="Remove cover image"
                                        >
                                            <X className="h-4 w-4 text-muted-foreground" />
                                        </Button>
                                    )}
                                </div>
                            </div>

                            {uploadError && <p className="text-xs font-medium text-destructive">{uploadError}</p>}

                            {form.data.cover_image_url && (
                                <img
                                    src={form.data.cover_image_url}
                                    alt="Cover preview"
                                    className="max-h-56 w-full rounded-lg border border-border bg-surface object-cover"
                                />
                            )}

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="cover_image_url" className="text-xs text-muted-foreground">
                                        Image URL (auto-filled on upload)
                                    </Label>
                                    <Input
                                        id="cover_image_url"
                                        type="text"
                                        value={form.data.cover_image_url}
                                        onChange={(e) => form.setData('cover_image_url', e.target.value)}
                                        placeholder="/media/blog/... or https://..."
                                    />
                                    <FieldError message={form.errors.cover_image_url} />
                                </div>
                                <div>
                                    <Label htmlFor="tags" className="text-xs text-muted-foreground">
                                        Tags (comma-separated)
                                    </Label>
                                    <Input
                                        id="tags"
                                        value={form.data.tags}
                                        onChange={(e) => form.setData('tags', e.target.value)}
                                        placeholder="ai, saas, productivity"
                                    />
                                </div>
                            </div>
                        </div>
                    </Card>

                    <Card className="p-6 space-y-4">
                        <div className="flex items-center gap-2">
                            <Globe className="h-4 w-4 text-primary" />
                            <h2 className="text-base font-semibold">SEO Metadata &amp; Google SERP Preview</h2>
                        </div>

                        <div className="rounded-lg border border-border bg-muted/30 p-4">
                            <p className="text-xs text-muted-foreground">/blog/{form.data.slug || 'post-slug'}</p>
                            <p className="mt-0.5 text-base font-medium text-blue-700 dark:text-blue-400">
                                {form.data.meta_title || form.data.title || 'Article Title'}
                            </p>
                            <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                {form.data.meta_description || form.data.excerpt || 'Add a 120–160 character meta description.'}
                            </p>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="focus_keyword">Focus keyword</Label>
                                <Input
                                    id="focus_keyword"
                                    value={form.data.focus_keyword}
                                    onChange={(e) => form.setData('focus_keyword', e.target.value)}
                                    placeholder="e.g. best ai crm tools"
                                />
                            </div>
                            <div>
                                <Label htmlFor="secondary_keywords">Secondary keywords (comma-separated)</Label>
                                <Input
                                    id="secondary_keywords"
                                    value={form.data.secondary_keywords}
                                    onChange={(e) => form.setData('secondary_keywords', e.target.value)}
                                />
                            </div>
                        </div>

                        <div>
                            <div className="flex justify-between">
                                <Label htmlFor="meta_title">Meta title</Label>
                                <span className="text-xs text-muted-foreground">{form.data.meta_title.length}/60</span>
                            </div>
                            <Input
                                id="meta_title"
                                value={form.data.meta_title}
                                onChange={(e) => form.setData('meta_title', e.target.value)}
                                maxLength={160}
                            />
                        </div>

                        <div>
                            <div className="flex justify-between">
                                <Label htmlFor="meta_description">Meta description</Label>
                                <span className="text-xs text-muted-foreground">{form.data.meta_description.length}/160</span>
                            </div>
                            <Textarea
                                id="meta_description"
                                rows={3}
                                value={form.data.meta_description}
                                onChange={(e) => form.setData('meta_description', e.target.value)}
                                maxLength={320}
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="canonical_url">Canonical URL (optional)</Label>
                                <Input
                                    id="canonical_url"
                                    type="url"
                                    value={form.data.canonical_url}
                                    onChange={(e) => form.setData('canonical_url', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="og_image_url">OG Image URL (optional)</Label>
                                <Input
                                    id="og_image_url"
                                    type="text"
                                    value={form.data.og_image_url}
                                    onChange={(e) => form.setData('og_image_url', e.target.value)}
                                    placeholder="/media/blog/... or https://..."
                                />
                            </div>
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.noindex}
                                onChange={(e) => form.setData('noindex', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Exclude from search engines (noindex)</span>
                        </label>
                    </Card>

                    <Card className="p-6 space-y-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <h2 className="text-base font-semibold">FAQ Rich Schema (JSON-LD)</h2>
                                <p className="text-xs text-muted-foreground">Adds Google FAQPage structured data to this article.</p>
                            </div>
                            <Button type="button" variant="secondary" size="sm" onClick={addFaq}>
                                <Plus className="mr-1 h-3.5 w-3.5" />
                                Add Q&amp;A
                            </Button>
                        </div>
                        {form.data.faq_schema.map((faq, idx) => (
                            <div key={idx} className="space-y-2 rounded-lg border border-border p-3">
                                <div className="flex items-center gap-2">
                                    <Input
                                        value={faq.question}
                                        onChange={(e) => updateFaq(idx, 'question', e.target.value)}
                                        placeholder="Question..."
                                    />
                                    <Button type="button" variant="ghost" size="sm" onClick={() => removeFaq(idx)}>
                                        <Trash2 className="h-4 w-4 text-destructive" />
                                    </Button>
                                </div>
                                <Textarea
                                    rows={2}
                                    value={faq.answer}
                                    onChange={(e) => updateFaq(idx, 'answer', e.target.value)}
                                    placeholder="Answer..."
                                />
                            </div>
                        ))}
                    </Card>
                </div>

                <div className="space-y-6 lg:col-span-4">
                    <Card className="p-6 space-y-4">
                        <h2 className="text-base font-semibold">Publishing</h2>
                        <div>
                            <Label htmlFor="status">Status</Label>
                            <NativeSelect id="status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                <option value="draft">Draft</option>
                                <option value="scheduled">Scheduled (auto-publish)</option>
                                <option value="published">Published</option>
                            </NativeSelect>
                        </div>
                        <div>
                            <Label htmlFor="published_at">Publish date &amp; time</Label>
                            <Input
                                id="published_at"
                                type="datetime-local"
                                value={form.data.published_at}
                                onChange={(e) => form.setData('published_at', e.target.value)}
                            />
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_featured}
                                onChange={(e) => form.setData('is_featured', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Feature at top of /blog</span>
                        </label>
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {form.processing ? 'Saving...' : isEdit ? 'Save blog post' : 'Create blog post'}
                        </Button>
                    </Card>

                    <Card className="p-6 space-y-3">
                        <div className="flex items-center justify-between">
                            <h2 className="text-base font-semibold">Live SEO Score</h2>
                            <span className="text-xl font-bold text-primary">{seo.score}/100</span>
                        </div>
                        <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full rounded-full bg-primary transition-all"
                                style={{ width: `${seo.score}%` }}
                            />
                        </div>
                        <ul className="space-y-2 pt-2 text-xs">
                            {seo.checks.map((c) => (
                                <li key={c.label} className="flex items-start gap-2">
                                    {c.pass ? (
                                        <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600" />
                                    ) : (
                                        <Circle className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                    )}
                                    <span className={c.pass ? 'text-foreground' : 'text-muted-foreground'}>{c.label}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </form>
        </AdminLayout>
    );
}
