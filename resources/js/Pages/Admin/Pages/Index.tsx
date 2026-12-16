import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, NativeSelect } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, FileCode2, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface PageRow {
    id: number;
    title: string;
    slug: string;
    public_url: string;
    status: string;
    show_in_nav: boolean;
    show_in_footer: boolean;
    footer_group: string;
    meta_title: string | null;
    meta_description: string | null;
    noindex: boolean;
    author: string | null;
    updated_at: string | null;
}

interface Props {
    pages: { data: PageRow[]; links: PaginationLink[]; total: number };
    filters: { q: string; status: string };
}

export default function Index({ pages, filters }: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);

    const search = (e: FormEvent) => {
        e.preventDefault();
        router.get('/admin/pages', { q, status }, { preserveState: true });
    };

    const remove = (page: PageRow) => {
        if (!window.confirm(`Delete page "${page.title}"?`)) return;
        router.delete(`/admin/pages/${page.id}`);
    };

    return (
        <AdminLayout>
            <Head title="Page Management — Admin" />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Page Management ({pages.total})</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Create and edit custom pages (or override About, Privacy, Terms) with full SEO controls.
                    </p>
                </div>
                <Button asChild>
                    <Link href="/admin/pages/create">
                        <Plus className="mr-1.5 h-4 w-4" />
                        New page
                    </Link>
                </Button>
            </div>

            <form onSubmit={search} className="mb-4 flex flex-wrap items-center gap-2">
                <Input
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder="Search title or slug..."
                    className="max-w-xs"
                />
                <NativeSelect value={status} onChange={(e) => setStatus(e.target.value)} className="w-40">
                    <option value="all">All statuses</option>
                    <option value="published">Published</option>
                    <option value="draft">Draft</option>
                </NativeSelect>
                <Button type="submit" variant="secondary">
                    Filter
                </Button>
            </form>

            <Card className="overflow-hidden">
                {pages.data.length === 0 ? (
                    <div className="p-10 text-center text-sm text-muted-foreground">
                        <FileCode2 className="mx-auto mb-2 h-6 w-6 opacity-60" />
                        No pages yet. Click <strong>New page</strong> to create your first SEO-managed page.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Page</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-4 py-3">Placement</th>
                                    <th className="px-4 py-3">SEO</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {pages.data.map((p) => (
                                    <tr key={p.id} className="hover:bg-muted/20">
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-foreground">{p.title}</div>
                                            <div className="font-mono text-xs text-muted-foreground">{p.public_url}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant={p.status === 'published' ? 'primary' : 'default'}>{p.status}</Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1">
                                                {p.show_in_nav && <Badge variant="default">Top Nav</Badge>}
                                                {p.show_in_footer && <Badge variant="default">Footer · {p.footer_group}</Badge>}
                                                {!p.show_in_nav && !p.show_in_footer && (
                                                    <span className="text-xs text-muted-foreground">Direct link only</span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {p.meta_title ? 'Custom meta' : 'Default'}
                                            {p.noindex ? ' · noindex' : ' · indexed'}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="inline-flex items-center gap-1.5">
                                                {p.status === 'published' && (
                                                    <Button asChild variant="ghost" size="sm">
                                                        <a href={p.public_url} target="_blank" rel="noreferrer" title="View page">
                                                            <ExternalLink className="h-4 w-4" />
                                                        </a>
                                                    </Button>
                                                )}
                                                <Button asChild variant="secondary" size="sm">
                                                    <Link href={`/admin/pages/${p.id}/edit`}>
                                                        <Pencil className="mr-1 h-3.5 w-3.5" />
                                                        Edit
                                                    </Link>
                                                </Button>
                                                <Button variant="ghost" size="sm" onClick={() => remove(p)} aria-label="Delete page">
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
            <Pagination links={pages.links} className="mt-4" />
        </AdminLayout>
    );
}
