import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BookOpen, Bot, ExternalLink, Pencil, Plus, Sparkles, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface PostRow {
    id: number;
    title: string;
    slug: string;
    category: string | null;
    status: string;
    is_featured: boolean;
    is_ai_generated: boolean;
    focus_keyword: string | null;
    seo_score: number;
    reading_time_minutes: number;
    views_count: number;
    author: string | null;
    published_at: string | null;
}

interface Props {
    posts: { data: PostRow[]; links: PaginationLink[]; total: number };
    filters: { q: string; status: string };
    categories: { id: number; name: string; slug: string }[];
    autoblog: {
        enabled: boolean;
        frequency: string;
        format: string;
        tone: string;
        auto_publish: boolean;
        topics: string;
        last_run_at: string;
    };
    stats: { total: number; published: number; drafts: number; avg_seo: number };
}

function seoBadgeClass(score: number): string {
    if (score >= 80) return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300';
    if (score >= 55) return 'bg-amber-500/15 text-amber-700 dark:text-amber-300';
    return 'bg-red-500/15 text-red-700 dark:text-red-300';
}

export default function Index({ posts, filters, categories, autoblog, stats }: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);
    const [tab, setTab] = useState<'posts' | 'generate' | 'autoblog'>('posts');

    const aiForm = useForm({
        topic: '',
        focus_keyword: '',
        format: 'roundup',
        tone: 'authoritative and practical',
        category_id: '',
        auto_publish: false,
    });

    const autoForm = useForm({
        enabled: autoblog.enabled,
        frequency: autoblog.frequency,
        format: autoblog.format,
        tone: autoblog.tone,
        auto_publish: autoblog.auto_publish,
        topics: autoblog.topics,
    });

    const search = (e: FormEvent) => {
        e.preventDefault();
        router.get('/admin/blog', { q, status }, { preserveState: true });
    };

    const generateNow = (e: FormEvent) => {
        e.preventDefault();
        aiForm.post('/admin/blog/generate-ai');
    };

    const saveAutoBlog = (e: FormEvent) => {
        e.preventDefault();
        autoForm.put('/admin/blog/autoblog');
    };

    const remove = (post: PostRow) => {
        if (!window.confirm(`Delete blog post "${post.title}"?`)) return;
        router.delete(`/admin/blog/${post.id}`);
    };

    return (
        <AdminLayout>
            <Head title="Blog & Auto-Blog SEO — Admin" />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Blog Management &amp; Auto-Blog SEO</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Write SEO-scored articles, generate AI posts linked to your directory products, or run scheduled Auto-Blog.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" onClick={() => setTab('generate')}>
                        <Sparkles className="mr-1.5 h-4 w-4 text-primary" />
                        AI SEO Post
                    </Button>
                    <Button asChild>
                        <Link href="/admin/blog/create">
                            <Plus className="mr-1.5 h-4 w-4" />
                            Write post
                        </Link>
                    </Button>
                </div>
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-4">
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Total Posts</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.total}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Published</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.published}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Average SEO Score</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.avg_seo}/100</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Auto-Blog Status</p>
                    <p className="mt-1 text-sm font-semibold">
                        {autoblog.enabled ? `Active (${autoblog.frequency})` : 'Paused'}
                    </p>
                </Card>
            </div>

            <div className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    onClick={() => setTab('posts')}
                    className={`rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'posts' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    All Posts ({posts.total})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('generate')}
                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'generate' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    <Sparkles className="h-4 w-4" />
                    Generate AI SEO Post
                </button>
                <button
                    type="button"
                    onClick={() => setTab('autoblog')}
                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'autoblog' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    <Bot className="h-4 w-4" />
                    Auto-Blog Scheduler
                </button>
            </div>

            {tab === 'posts' && (
                <>
                    <form onSubmit={search} className="mb-4 flex flex-wrap items-center gap-2">
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search title, keyword, or category..."
                            className="max-w-xs"
                        />
                        <NativeSelect value={status} onChange={(e) => setStatus(e.target.value)} className="w-40">
                            <option value="all">All statuses</option>
                            <option value="published">Published</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="draft">Draft</option>
                        </NativeSelect>
                        <Button type="submit" variant="secondary">
                            Filter
                        </Button>
                    </form>

                    <Card className="overflow-hidden">
                        {posts.data.length === 0 ? (
                            <div className="p-10 text-center text-sm text-muted-foreground">
                                <BookOpen className="mx-auto mb-2 h-6 w-6 opacity-60" />
                                No blog posts yet. Write a post or click <strong>AI SEO Post</strong> to generate one automatically.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-3">Post</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3">Focus Keyword</th>
                                            <th className="px-4 py-3">SEO Score</th>
                                            <th className="px-4 py-3 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {posts.data.map((p) => (
                                            <tr key={p.id} className="hover:bg-muted/20">
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-1.5 font-medium text-foreground">
                                                        {p.title}
                                                        {p.is_ai_generated && <Badge variant="default">AI</Badge>}
                                                        {p.is_featured && <Badge variant="primary">Featured</Badge>}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        /blog/{p.slug} · {p.reading_time_minutes} min · {p.views_count} views
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Badge variant={p.status === 'published' ? 'primary' : 'default'}>{p.status}</Badge>
                                                </td>
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {p.focus_keyword || '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${seoBadgeClass(p.seo_score)}`}>
                                                        {p.seo_score}/100
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="inline-flex items-center gap-1.5">
                                                        {p.status === 'published' && (
                                                            <Button asChild variant="ghost" size="sm">
                                                                <a href={`/blog/${p.slug}`} target="_blank" rel="noreferrer" title="View live post">
                                                                    <ExternalLink className="h-4 w-4" />
                                                                </a>
                                                            </Button>
                                                        )}
                                                        <Button asChild variant="secondary" size="sm">
                                                            <Link href={`/admin/blog/${p.id}/edit`}>
                                                                <Pencil className="mr-1 h-3.5 w-3.5" />
                                                                Edit
                                                            </Link>
                                                        </Button>
                                                        <Button variant="ghost" size="sm" onClick={() => remove(p)} aria-label="Delete post">
                                                            <Trash2 className="h-4 w-4 text-destructive" />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Card>
                    <Pagination links={posts.links} className="mt-4" />
                </>
            )}

            {tab === 'generate' && (
                <Card className="max-w-2xl p-6">
                    <h2 className="text-lg font-semibold">Generate AI SEO Blog Post</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Uses your configured Super Admin AI provider (with automatic directory-backed fallback) to write a full SEO article with internal links to your published products, meta tags, and FAQ schema.
                    </p>
                    <form onSubmit={generateNow} className="mt-5 space-y-4">
                        <div>
                            <Label htmlFor="ai_topic">Article topic (leave blank to auto-pick from directory)</Label>
                            <Input
                                id="ai_topic"
                                value={aiForm.data.topic}
                                onChange={(e) => aiForm.setData('topic', e.target.value)}
                                placeholder="e.g. Best AI Productivity Tools for Remote Teams in 2026"
                            />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="ai_kw">Focus SEO keyword (optional)</Label>
                                <Input
                                    id="ai_kw"
                                    value={aiForm.data.focus_keyword}
                                    onChange={(e) => aiForm.setData('focus_keyword', e.target.value)}
                                    placeholder="e.g. ai productivity tools"
                                />
                            </div>
                            <div>
                                <Label htmlFor="ai_cat">Directory category to feature</Label>
                                <NativeSelect
                                    id="ai_cat"
                                    value={aiForm.data.category_id}
                                    onChange={(e) => aiForm.setData('category_id', e.target.value)}
                                >
                                    <option value="">Auto-select category</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="ai_format">SEO format</Label>
                                <NativeSelect
                                    id="ai_format"
                                    value={aiForm.data.format}
                                    onChange={(e) => aiForm.setData('format', e.target.value)}
                                >
                                    <option value="roundup">Listicle / Tool Roundup</option>
                                    <option value="guide">How-To / Buyer&apos;s Guide</option>
                                    <option value="comparison">Tool Comparison</option>
                                    <option value="trends">Industry Trends</option>
                                    <option value="spotlight">Product Spotlight</option>
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor="ai_tone">Writing tone</Label>
                                <Input
                                    id="ai_tone"
                                    value={aiForm.data.tone}
                                    onChange={(e) => aiForm.setData('tone', e.target.value)}
                                />
                            </div>
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={aiForm.data.auto_publish}
                                onChange={(e) => aiForm.setData('auto_publish', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Publish immediately (unchecked saves as draft for review)</span>
                        </label>
                        <Button type="submit" disabled={aiForm.processing}>
                            <Sparkles className="mr-1.5 h-4 w-4" />
                            {aiForm.processing ? 'Generating SEO article...' : 'Generate SEO Blog Post'}
                        </Button>
                    </form>
                </Card>
            )}

            {tab === 'autoblog' && (
                <Card className="max-w-2xl p-6">
                    <h2 className="text-lg font-semibold">Auto-Blog SEO Scheduler</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Automatically generate SEO-optimized blog posts on a schedule via <code className="rounded bg-muted px-1">php artisan blog:auto-generate</code>.
                        {autoblog.last_run_at && ` Last run: ${new Date(autoblog.last_run_at).toLocaleString()}.`}
                    </p>
                    <form onSubmit={saveAutoBlog} className="mt-5 space-y-4">
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <input
                                type="checkbox"
                                checked={autoForm.data.enabled}
                                onChange={(e) => autoForm.setData('enabled', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Enable automatic SEO blog generation</span>
                        </label>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="ab_freq">Publishing cadence</Label>
                                <NativeSelect
                                    id="ab_freq"
                                    value={autoForm.data.frequency}
                                    onChange={(e) => autoForm.setData('frequency', e.target.value)}
                                >
                                    <option value="daily">Daily</option>
                                    <option value="every_3_days">Every 3 days</option>
                                    <option value="weekly">Weekly</option>
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor="ab_format">Default article format</Label>
                                <NativeSelect
                                    id="ab_format"
                                    value={autoForm.data.format}
                                    onChange={(e) => autoForm.setData('format', e.target.value)}
                                >
                                    <option value="roundup">Listicle / Tool Roundup</option>
                                    <option value="guide">How-To / Buyer&apos;s Guide</option>
                                    <option value="comparison">Tool Comparison</option>
                                    <option value="trends">Industry Trends</option>
                                </NativeSelect>
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="ab_topics">Topic / keyword queue (one per line, optional)</Label>
                            <Textarea
                                id="ab_topics"
                                rows={5}
                                value={autoForm.data.topics}
                                onChange={(e) => autoForm.setData('topics', e.target.value)}
                                placeholder="Best AI Coding Assistants for Indie Hackers&#10;Top Micro-SaaS Analytics Tools Compared&#10;How to Launch Your AI Startup and Get First 100 Users"
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                If left blank, Auto-Blog rotates through your directory categories and top-voted products automatically.
                            </p>
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={autoForm.data.auto_publish}
                                onChange={(e) => autoForm.setData('auto_publish', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Auto-publish generated posts immediately (otherwise save as drafts)</span>
                        </label>

                        <Button type="submit" disabled={autoForm.processing}>
                            {autoForm.processing ? 'Saving...' : 'Save Auto-Blog settings'}
                        </Button>
                    </form>
                </Card>
            )}
        </AdminLayout>
    );
}
