import { BlogHeader, formatLabels, useLiveReload } from '@/Components/blog/BlogAdmin';
import { GenerateDialog } from '@/Components/blog/GenerateDialog';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/react';
import { Loader2, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Topic {
    id: number;
    title: string;
    primary_keyword: string | null;
    secondary_keywords: string[] | null;
    format: string;
    category: string | null;
    angle: string | null;
    source: string;
    status: string;
    relevance: number | null;
    priority: number;
    search_volume: number | null;
    keyword_difficulty: number | null;
    expires_at: string | null;
    sources: { outlet: string; title: string; url: string }[];
}

interface Props {
    topics: { data: Topic[]; links: PaginationLink[] };
    filters: { status: string; q: string };
    counts: Record<string, number>;
    searching: boolean;
    categories: string[];
}

const labels: Record<string, string> = { backlog: 'Backlog', in_use: 'In the calendar', used: 'Written', rejected: 'Rejected', expired: 'Expired', all: 'All' };
const sources: Record<string, string> = { manual: 'Your idea', keyword: 'Your keyword', ai: 'AI', trend: 'Trending' };

export default function Topics({ topics, filters, counts, searching, categories }: Props) {
    const [q, setQ] = useState(filters.q);
    const [selected, setSelected] = useState<number[]>([]);
    const [editing, setEditing] = useState<Topic | null>(null);
    const add = useForm({ lines: '', kind: 'topic', category: '' });
    useLiveReload(searching, ['topics', 'counts', 'searching'], 5000);

    const filter = (next: Partial<Props['filters']>) => {
        setSelected([]);
        router.get('/admin/blog/topics', { ...filters, q, ...next }, { preserveState: true, preserveScroll: true });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        add.post('/admin/blog/topics', { preserveScroll: true, onSuccess: () => add.reset('lines') });
    };
    const remove = (t: Topic) => {
        if (window.confirm(`Delete "${t.title}"?`)) router.delete(`/admin/blog/topics/${t.id}`, { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Blog topics" />
            <BlogHeader
                title="Topics"
                description="The automation writes the topic with the highest priority next. It looks for technology news every day and for lasting subjects when the backlog runs low, and leaves out duplicates."
                actions={
                    <>
                        <Button variant="secondary" disabled={searching} onClick={() => router.post('/admin/blog/topics/discover', {}, { preserveScroll: true })}>
                            {searching ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Search className="h-4 w-4" aria-hidden="true" />}
                            {searching ? 'Finding topics…' : 'Find topics with AI'}
                        </Button>
                        {selected.length > 0 && <GenerateDialog topicIds={selected} label={`Generate ${selected.length} selected`} />}
                    </>
                }
            />
            <div className="grid gap-6 xl:grid-cols-[1fr_20rem]">
                <div className="min-w-0">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            filter({});
                        }}
                        className="mb-4 flex flex-wrap gap-2"
                    >
                        <Input aria-label="Search topics" className="max-w-xs" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search topics or keywords" />
                        <NativeSelect aria-label="Status" className="w-48" value={filters.status} onChange={(e) => filter({ status: e.target.value })}>
                            {Object.entries(labels).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {v === 'all' ? l : `${l} (${counts[v] ?? 0})`}
                                </option>
                            ))}
                        </NativeSelect>
                        <Button type="submit" variant="secondary">
                            Search
                        </Button>
                    </form>
                    <Card className="overflow-x-auto">
                        {topics.data.length === 0 ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">No topics here. Add your own ideas, or let the AI find some.</p>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="w-8 px-4 py-2.5" />
                                        <th className="py-2.5 pr-4 font-medium">Topic</th>
                                        <th className="hidden px-4 py-2.5 font-medium sm:table-cell">Source</th>
                                        <th className="px-4 py-2.5 text-right font-medium">Priority</th>
                                        <th className="px-4 py-2.5" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {topics.data.map((t) => (
                                        <tr key={t.id} className="align-top">
                                            <td className="px-4 py-3">
                                                {t.status === 'backlog' && (
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Select ${t.title}`}
                                                        checked={selected.includes(t.id)}
                                                        disabled={!selected.includes(t.id) && selected.length >= 20}
                                                        onChange={(e) => setSelected((s) => (e.target.checked ? [...s, t.id] : s.filter((id) => id !== t.id)))}
                                                        className="h-4 w-4 rounded border-border"
                                                    />
                                                )}
                                            </td>
                                            <td className="py-3 pr-4">
                                                <p className="font-medium">{t.title}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[t.primary_keyword, formatLabels[t.format], t.category].filter(Boolean).join(' · ')}
                                                    {t.search_volume !== null && ` · ${t.search_volume.toLocaleString('en-US')} searches a month`}
                                                    {t.keyword_difficulty !== null && ` · difficulty ${t.keyword_difficulty}`}
                                                </p>
                                                {t.sources.length > 0 && (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        In the news:{' '}
                                                        {t.sources.map((s, i) => (
                                                            <span key={s.url}>
                                                                {i > 0 && ', '}
                                                                <a href={s.url} target="_blank" rel="noreferrer" title={s.title} className="text-primary hover:underline">
                                                                    {s.outlet}
                                                                </a>
                                                            </span>
                                                        ))}
                                                        {t.status === 'backlog' && t.expires_at && ` · until ${formatDate(t.expires_at)}`}
                                                    </p>
                                                )}
                                                {filters.status === 'all' && <Badge className="mt-1">{labels[t.status] ?? t.status}</Badge>}
                                            </td>
                                            <td className="hidden whitespace-nowrap px-4 py-3 text-muted-foreground sm:table-cell">{sources[t.source] ?? t.source}</td>
                                            <td className="px-4 py-3 text-right tabular-nums">{t.priority}</td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right">
                                                {['backlog', 'rejected', 'expired'].includes(t.status) && (
                                                    <Button size="sm" variant="ghost" onClick={() => setEditing(t)}>
                                                        Edit
                                                    </Button>
                                                )}
                                                {t.status !== 'in_use' && (
                                                    <Button size="sm" variant="ghost" className="text-destructive" onClick={() => remove(t)}>
                                                        Delete
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </Card>
                    <Pagination links={topics.links} className="mt-4" />
                </div>
                <Card className="h-fit p-5">
                    <form onSubmit={submit} className="space-y-3">
                        <h2 className="font-semibold">Add your own</h2>
                        <NativeSelect aria-label="Type" value={add.data.kind} onChange={(e) => add.setData('kind', e.target.value)}>
                            <option value="topic">Topic ideas</option>
                            <option value="keyword">Keywords</option>
                        </NativeSelect>
                        <div>
                            <Label htmlFor="lines">One per line</Label>
                            <Textarea id="lines" rows={6} value={add.data.lines} onChange={(e) => add.setData('lines', e.target.value)} />
                            <FieldError message={add.errors.lines} />
                        </div>
                        <div>
                            <Label htmlFor="add-category">Category (optional)</Label>
                            <Input id="add-category" list="topic-categories" value={add.data.category} onChange={(e) => add.setData('category', e.target.value)} />
                            <datalist id="topic-categories">
                                {categories.map((c) => (
                                    <option key={c} value={c} />
                                ))}
                            </datalist>
                        </div>
                        <Button type="submit" className="w-full" disabled={add.processing}>
                            Add
                        </Button>
                    </form>
                </Card>
            </div>
            {editing && <TopicDialog key={editing.id} topic={editing} onClose={() => setEditing(null)} />}
        </AdminLayout>
    );
}

type TopicField = 'title' | 'primary_keyword' | 'secondary' | 'category' | 'angle' | 'priority' | 'search_volume' | 'keyword_difficulty';

function TopicDialog({ topic, onClose }: { topic: Topic; onClose: () => void }) {
    const form = useForm({
        title: topic.title,
        primary_keyword: topic.primary_keyword ?? '',
        secondary: (topic.secondary_keywords ?? []).join(', '),
        format: topic.format,
        category: topic.category ?? '',
        angle: topic.angle ?? '',
        priority: String(topic.priority),
        search_volume: topic.search_volume?.toString() ?? '',
        keyword_difficulty: topic.keyword_difficulty?.toString() ?? '',
        status: topic.status === 'expired' ? 'backlog' : topic.status,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform(
            ({ secondary, ...d }) =>
                ({
                    ...d,
                    secondary_keywords: secondary
                        .split(',')
                        .map((s) => s.trim())
                        .filter(Boolean),
                    search_volume: d.search_volume || null,
                    keyword_difficulty: d.keyword_difficulty || null,
                }) as never,
        );
        form.put(`/admin/blog/topics/${topic.id}`, { preserveScroll: true, onSuccess: onClose });
    };
    const field = (name: TopicField, label: string, type = 'text') => (
        <div>
            <Label htmlFor={`t-${name}`}>{label}</Label>
            <Input id={`t-${name}`} type={type} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
            <FieldError message={form.errors[name]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Edit topic</DialogTitle>
                    </DialogHeader>
                    {field('title', 'Topic')}
                    {field('primary_keyword', 'Primary keyword')}
                    {field('secondary', 'Secondary keywords, separated by commas')}
                    {field('angle', 'Angle or notes for the writer')}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="t-format">Format</Label>
                            <NativeSelect id="t-format" value={form.data.format} onChange={(e) => form.setData('format', e.target.value)}>
                                {Object.entries(formatLabels).map(([v, l]) => (
                                    <option key={v} value={v}>
                                        {l}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {field('category', 'Category')}
                        {field('priority', 'Priority (0 to 200)', 'number')}
                        <div>
                            <Label htmlFor="t-status">Status</Label>
                            <NativeSelect id="t-status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                <option value="backlog">Backlog</option>
                                <option value="rejected">Rejected</option>
                            </NativeSelect>
                        </div>
                        {field('search_volume', 'Monthly searches', 'number')}
                        {field('keyword_difficulty', 'Keyword difficulty', 'number')}
                    </div>
                    <p className="text-xs text-muted-foreground">Fill in search figures only from a keyword tool. The system never makes them up.</p>
                    <DialogFooter>
                        <Button variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
