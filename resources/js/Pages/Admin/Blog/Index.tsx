import { BlogHeader, BlogStatus, Stat } from '@/Components/blog/BlogAdmin';
import { GenerateDialog } from '@/Components/blog/GenerateDialog';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, NativeSelect } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDateTime } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, ExternalLink, Pencil, Plus, Trash2 } from 'lucide-react';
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
    problems: number;
    author: string | null;
    published_at: string | null;
}

interface Props {
    posts: { data: PostRow[]; links: PaginationLink[]; total: number };
    filters: { q: string; status: string };
    stats: { total: number; published: number; drafts: number; review: number; avg_seo: number };
}

const scoreClass = (score: number) => (score >= 80 ? 'text-success' : score >= 55 ? 'text-warning' : 'text-destructive');
const bulkLabels: Record<string, string> = { approve: 'Approve', publish: 'Publish now', unpublish: 'Take offline', delete: 'Delete' };

export default function Index({ posts, filters, stats }: Props) {
    const [q, setQ] = useState(filters.q);
    const [selected, setSelected] = useState<number[]>([]);

    const show = (status: string) => {
        setSelected([]);
        router.get('/admin/blog', { q, status }, { preserveState: true });
    };
    const search = (e: FormEvent) => {
        e.preventDefault();
        show(filters.status);
    };
    const remove = (post: PostRow) => {
        if (window.confirm(`Delete blog post "${post.title}"?`)) router.delete(`/admin/blog/${post.id}`, { preserveScroll: true });
    };
    const bulk = (action: string) => {
        if (action !== 'approve' && !window.confirm(`${bulkLabels[action]}: ${selected.length} selected?`)) return;
        router.post('/admin/blog/bulk', { action, ids: selected }, { preserveScroll: true, onSuccess: () => setSelected([]) });
    };
    const all = posts.data.length > 0 && posts.data.every((p) => selected.includes(p.id));

    return (
        <AdminLayout>
            <Head title="Blog" />
            <BlogHeader
                title="Blog"
                actions={
                    <>
                        <GenerateDialog variant="secondary" />
                        <Button asChild>
                            <Link href="/admin/blog/create">
                                <Plus className="h-4 w-4" aria-hidden="true" />
                                Write post
                            </Link>
                        </Button>
                    </>
                }
            />

            <div className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Posts" value={stats.total} />
                <Stat label="Published" value={stats.published} />
                <Stat label="Awaiting approval" value={stats.review} href="/admin/blog?status=review" />
                <Stat label="Average SEO score" value={stats.total ? `${stats.avg_seo}/100` : '–'} />
            </div>

            <form onSubmit={search} className="mb-4 flex flex-wrap items-center gap-2">
                <Input value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search posts" placeholder="Search title, keyword or category" className="max-w-xs" />
                <NativeSelect value={filters.status} onChange={(e) => show(e.target.value)} aria-label="Status" className="w-48">
                    <option value="all">All statuses</option>
                    <option value="review">Awaiting approval</option>
                    <option value="published">Published</option>
                    <option value="scheduled">Scheduled</option>
                    <option value="draft">Draft</option>
                </NativeSelect>
                <Button type="submit" variant="secondary">
                    Search
                </Button>
                {selected.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 sm:ml-auto">
                        <span className="text-sm text-muted-foreground">{selected.length} selected</span>
                        {Object.entries(bulkLabels).map(([action, label]) => (
                            <Button key={action} size="sm" variant={action === 'delete' ? 'destructive' : 'secondary'} onClick={() => bulk(action)}>
                                {label}
                            </Button>
                        ))}
                    </div>
                )}
            </form>

            <Card className="overflow-hidden">
                {posts.data.length === 0 ? (
                    <div className="p-10 text-center text-sm text-muted-foreground">
                        <BookOpen className="mx-auto mb-2 h-6 w-6 opacity-60" aria-hidden="true" />
                        {filters.q || filters.status !== 'all' ? 'No post matches.' : 'No posts yet. Write one, or let the AI write it.'}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                                <tr>
                                    <th className="w-8 px-4 py-3">
                                        <input
                                            type="checkbox"
                                            aria-label="Select all"
                                            className="h-4 w-4 rounded border-border"
                                            checked={all}
                                            onChange={() => setSelected(all ? [] : posts.data.map((p) => p.id))}
                                        />
                                    </th>
                                    <th className="py-3 pr-4 font-medium">Post</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="hidden px-4 py-3 font-medium lg:table-cell">Keyword</th>
                                    <th className="px-4 py-3 text-right font-medium">SEO</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {posts.data.map((p) => {
                                    const view = p.status === 'published' ? 'View post' : 'Preview post';
                                    return (
                                        <tr key={p.id} className="align-top hover:bg-muted/20">
                                            <td className="px-4 py-3">
                                                <input
                                                    type="checkbox"
                                                    aria-label={`Select ${p.title}`}
                                                    className="h-4 w-4 rounded border-border"
                                                    checked={selected.includes(p.id)}
                                                    onChange={(e) => setSelected((s) => (e.target.checked ? [...s, p.id] : s.filter((id) => id !== p.id)))}
                                                />
                                            </td>
                                            <td className="py-3 pr-4">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Link href={`/admin/blog/${p.id}/edit`} className="font-medium hover:text-primary">
                                                        {p.title}
                                                    </Link>
                                                    {p.is_ai_generated && <Badge>AI</Badge>}
                                                    {p.is_featured && <Badge variant="primary">Featured</Badge>}
                                                </div>
                                                <div className="text-xs text-muted-foreground">{[p.category, `${p.reading_time_minutes} min`, `${p.views_count} views`].filter(Boolean).join(' · ')}</div>
                                            </td>
                                            <td className="px-4 py-3">
                                                <BlogStatus status={p.status} />
                                                {p.published_at && <p className="mt-1 whitespace-nowrap text-xs text-muted-foreground">{formatDateTime(p.published_at)}</p>}
                                                {p.status === 'review' && p.problems > 0 && (
                                                    <p className="mt-1 text-xs text-destructive">
                                                        {p.problems} failed {p.problems === 1 ? 'check' : 'checks'}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="hidden px-4 py-3 text-muted-foreground lg:table-cell">{p.focus_keyword || '–'}</td>
                                            <td className={`px-4 py-3 text-right font-medium tabular-nums ${scoreClass(p.seo_score)}`}>{p.seo_score}</td>
                                            <td className="px-4 py-3">
                                                <div className="flex justify-end gap-1">
                                                    <Button asChild variant="ghost" size="sm">
                                                        <a href={`/blog/${p.slug}`} target="_blank" rel="noreferrer" aria-label={view} title={view}>
                                                            <ExternalLink className="h-4 w-4" />
                                                        </a>
                                                    </Button>
                                                    <Button asChild variant="ghost" size="sm">
                                                        <Link href={`/admin/blog/${p.id}/edit`} aria-label="Edit post" title="Edit post">
                                                            <Pencil className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button variant="ghost" size="sm" onClick={() => remove(p)} aria-label="Delete post" title="Delete post">
                                                        <Trash2 className="h-4 w-4 text-destructive" />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
            <Pagination links={posts.links} className="mt-4" />
        </AdminLayout>
    );
}
