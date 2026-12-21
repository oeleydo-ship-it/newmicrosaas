import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, ExternalLink, EyeOff, Flag, FolderPlus, Pencil, RotateCcw, Settings, ShieldAlert, Trash2, X } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface TopicRow {
    id: number;
    name: string;
    slug: string;
    description: string;
    sort_order: number;
    posts_count: number;
}

interface FlagRow {
    id: number;
    flaggable_type: 'post' | 'comment';
    flaggable_id: number;
    reason: string;
    reason_label: string;
    details: string | null;
    status: string;
    reporter: string;
    reviewer: string | null;
    created_at: string | null;
    target: {
        title: string;
        excerpt: string;
        author: string;
        url: string;
        is_hidden: boolean;
        is_deleted: boolean;
    } | null;
}

interface Props {
    topics: TopicRow[];
    flags: FlagRow[];
    flag_status: string;
    stats: { topics: number; posts: number; hidden_posts: number; open_flags: number };
    forum_settings: {
        forum_enabled: boolean;
        forum_allow_posts: boolean;
        forum_allow_comments: boolean;
        forum_allow_external_links: boolean;
        forum_auto_hide_flags_threshold: number;
        forum_blocked_keywords: string;
    };
}

export default function AdminForumIndex({ topics, flags, flag_status, stats, forum_settings }: Props) {
    const [tab, setTab] = useState<'topics' | 'flags' | 'settings'>(stats.open_flags > 0 ? 'flags' : 'topics');
    const isSuperAdmin = !!(usePage().props.auth as { is_super_admin?: boolean })?.is_super_admin;
    const [editingId, setEditingId] = useState<number | null>(null);

    const createForm = useForm({ name: '', slug: '', description: '', sort_order: topics.length + 1 });
    const editForm = useForm({ name: '', slug: '', description: '', sort_order: 0 });
    const settingsForm = useForm({ ...forum_settings });

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.post('/admin/forum/topics', {
            preserveScroll: true,
            onSuccess: () => createForm.reset(),
        });
    };

    const startEdit = (t: TopicRow) => {
        setEditingId(t.id);
        editForm.setData({ name: t.name, slug: t.slug, description: t.description, sort_order: t.sort_order });
    };

    const submitEdit = (e: FormEvent, id: number) => {
        e.preventDefault();
        editForm.put(`/admin/forum/topics/${id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    };

    const deleteTopic = (t: TopicRow) => {
        if (!window.confirm(`Delete forum category "${t.name}"?`)) return;
        router.delete(`/admin/forum/topics/${t.id}`, { preserveScroll: true });
    };

    const resolveFlag = (flagId: number, action: 'hide' | 'restore' | 'delete' | 'dismiss') => {
        router.post(`/admin/forum/flags/${flagId}/resolve`, { action }, { preserveScroll: true });
    };

    const saveSettings = (e: FormEvent) => {
        e.preventDefault();
        settingsForm.put('/admin/forum/settings', { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Forum Management — Admin" />
            <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Community Forum Management</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Manage forum categories, review spam &amp; flagged reports, and configure community anti-spam controls.
                    </p>
                </div>
                {isSuperAdmin && (
                    <Button asChild variant="secondary">
                        <Link href="/admin/forum/automation">Automatic threads</Link>
                    </Button>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-4">
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Forum Categories</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.topics}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Active Posts</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.posts}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Hidden / Spam Posts</p>
                    <p className="mt-1 text-2xl font-semibold">{stats.hidden_posts}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-xs text-muted-foreground">Open Spam Flags</p>
                    <p className="mt-1 text-2xl font-semibold text-primary">{stats.open_flags}</p>
                </Card>
            </div>

            <div className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    onClick={() => setTab('topics')}
                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'topics' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    <FolderPlus className="h-4 w-4" />
                    Categories ({topics.length})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('flags')}
                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'flags' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    <Flag className="h-4 w-4" />
                    Spam &amp; Flags ({stats.open_flags})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('settings')}
                    className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium ${tab === 'settings' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                >
                    <Settings className="h-4 w-4" />
                    Forum Settings &amp; Anti-Spam
                </button>
            </div>

            {tab === 'topics' && (
                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="p-5 lg:col-span-4">
                        <h2 className="mb-4 text-base font-semibold">Add Forum Category</h2>
                        <form onSubmit={submitCreate} className="space-y-3">
                            <div>
                                <Label htmlFor="t-name">Category name</Label>
                                <Input
                                    id="t-name"
                                    value={createForm.data.name}
                                    onChange={(e) => createForm.setData('name', e.target.value)}
                                    placeholder="e.g. Marketing & Growth"
                                    required
                                />
                                {createForm.errors.name && <p className="mt-1 text-xs text-destructive">{createForm.errors.name}</p>}
                            </div>
                            <div>
                                <Label htmlFor="t-slug">Slug (optional)</Label>
                                <Input
                                    id="t-slug"
                                    value={createForm.data.slug}
                                    onChange={(e) => createForm.setData('slug', e.target.value)}
                                    placeholder="auto-generated-from-name"
                                />
                                {createForm.errors.slug && <p className="mt-1 text-xs text-destructive">{createForm.errors.slug}</p>}
                            </div>
                            <div>
                                <Label htmlFor="t-desc">Description</Label>
                                <Textarea
                                    id="t-desc"
                                    rows={2}
                                    value={createForm.data.description}
                                    onChange={(e) => createForm.setData('description', e.target.value)}
                                    placeholder="What should members discuss here?"
                                />
                            </div>
                            <div>
                                <Label htmlFor="t-order">Sort order</Label>
                                <Input
                                    id="t-order"
                                    type="number"
                                    min={0}
                                    value={createForm.data.sort_order}
                                    onChange={(e) => createForm.setData('sort_order', Number(e.target.value))}
                                />
                            </div>
                            <Button type="submit" className="w-full" disabled={createForm.processing}>
                                Add Category
                            </Button>
                        </form>
                    </Card>

                    <Card className="overflow-hidden lg:col-span-8">
                        <div className="divide-y divide-border">
                            {topics.map((t) => (
                                <div key={t.id} className="p-4">
                                    {editingId === t.id ? (
                                        <form onSubmit={(e) => submitEdit(e, t.id)} className="space-y-3">
                                            <div className="grid gap-3 sm:grid-cols-3">
                                                <Input
                                                    value={editForm.data.name}
                                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                                    required
                                                />
                                                <Input
                                                    value={editForm.data.slug}
                                                    onChange={(e) => editForm.setData('slug', e.target.value)}
                                                    required
                                                />
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    value={editForm.data.sort_order}
                                                    onChange={(e) => editForm.setData('sort_order', Number(e.target.value))}
                                                />
                                            </div>
                                            <Input
                                                value={editForm.data.description}
                                                onChange={(e) => editForm.setData('description', e.target.value)}
                                                placeholder="Description"
                                            />
                                            <div className="flex gap-2">
                                                <Button type="submit" size="sm" disabled={editForm.processing}>
                                                    <Check className="mr-1 h-3.5 w-3.5" /> Save
                                                </Button>
                                                <Button type="button" size="sm" variant="ghost" onClick={() => setEditingId(null)}>
                                                    <X className="mr-1 h-3.5 w-3.5" /> Cancel
                                                </Button>
                                            </div>
                                        </form>
                                    ) : (
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center gap-2">
                                                    <span className="font-semibold text-foreground">{t.name}</span>
                                                    <span className="font-mono text-xs text-muted-foreground">t/{t.slug}</span>
                                                    <Badge variant="default">{t.posts_count} posts</Badge>
                                                </div>
                                                {t.description && <p className="mt-1 text-xs text-muted-foreground">{t.description}</p>}
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <Button size="sm" variant="secondary" onClick={() => startEdit(t)}>
                                                    <Pencil className="mr-1 h-3.5 w-3.5" /> Edit
                                                </Button>
                                                <Button size="sm" variant="ghost" onClick={() => deleteTopic(t)} aria-label="Delete category">
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Card>
                </div>
            )}

            {tab === 'flags' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap gap-2">
                        {(['open', 'resolved', 'dismissed', 'all'] as const).map((st) => (
                            <button
                                key={st}
                                type="button"
                                onClick={() => router.get('/admin/forum', { flag_status: st }, { preserveState: true })}
                                className={`rounded-full px-3 py-1 text-xs font-medium capitalize ${
                                    flag_status === st ? 'bg-primary text-primary-foreground' : 'border border-border bg-surface text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {st}
                            </button>
                        ))}
                    </div>

                    <Card className="divide-y divide-border">
                        {flags.length === 0 ? (
                            <div className="p-10 text-center text-sm text-muted-foreground">
                                <ShieldAlert className="mx-auto mb-2 h-6 w-6 opacity-60" />
                                No flagged forum items in this view.
                            </div>
                        ) : (
                            flags.map((f) => (
                                <div key={f.id} className="flex flex-wrap items-start justify-between gap-4 p-4">
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant={f.reason === 'spam' ? 'destructive' : 'warning'}>{f.reason_label}</Badge>
                                            <Badge variant="default">{f.flaggable_type}</Badge>
                                            <Badge variant={f.status === 'open' ? 'primary' : 'default'}>{f.status}</Badge>
                                            {f.target?.is_hidden && <Badge variant="warning">Hidden</Badge>}
                                            {f.target?.is_deleted && <Badge variant="destructive">Deleted</Badge>}
                                        </div>
                                        {f.target && (
                                            <>
                                                <div className="flex items-center gap-2 font-semibold text-foreground">
                                                    <span>{f.target.title}</span>
                                                    <a href={f.target.url} target="_blank" rel="noreferrer" className="text-primary hover:underline">
                                                        <ExternalLink className="h-3.5 w-3.5" />
                                                    </a>
                                                </div>
                                                <p className="text-xs text-muted-foreground">{f.target.excerpt}</p>
                                            </>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            Reported by <strong>{f.reporter}</strong>
                                            {f.details ? ` — "${f.details}"` : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {!f.target?.is_hidden ? (
                                            <Button size="sm" variant="secondary" onClick={() => resolveFlag(f.id, 'hide')}>
                                                <EyeOff className="mr-1 h-3.5 w-3.5" /> Mark Spam / Hide
                                            </Button>
                                        ) : (
                                            <Button size="sm" variant="secondary" onClick={() => resolveFlag(f.id, 'restore')}>
                                                <RotateCcw className="mr-1 h-3.5 w-3.5" /> Restore
                                            </Button>
                                        )}
                                        <Button size="sm" variant="ghost" onClick={() => resolveFlag(f.id, 'dismiss')}>
                                            Dismiss
                                        </Button>
                                        <Button size="sm" variant="ghost" onClick={() => resolveFlag(f.id, 'delete')} aria-label="Delete content">
                                            <Trash2 className="h-4 w-4 text-destructive" />
                                        </Button>
                                    </div>
                                </div>
                            ))
                        )}
                    </Card>
                </div>
            )}

            {tab === 'settings' && (
                <Card className="max-w-2xl p-6">
                    <h2 className="mb-1 text-lg font-semibold">Forum Controls &amp; Anti-Spam Settings</h2>
                    <p className="mb-5 text-sm text-muted-foreground">
                        Control community participation, automatic spam hiding, and blocked keywords.
                    </p>
                    <form onSubmit={saveSettings} className="space-y-4">
                        <label className="flex items-center gap-2.5 text-sm font-medium">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.forum_enabled}
                                onChange={(e) => settingsForm.setData('forum_enabled', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Enable Community Forum publicly</span>
                        </label>
                        <label className="flex items-center gap-2.5 text-sm">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.forum_allow_posts}
                                onChange={(e) => settingsForm.setData('forum_allow_posts', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Allow members to create new forum posts</span>
                        </label>
                        <label className="flex items-center gap-2.5 text-sm">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.forum_allow_comments}
                                onChange={(e) => settingsForm.setData('forum_allow_comments', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Allow members to post comments &amp; replies</span>
                        </label>
                        <label className="flex items-center gap-2.5 text-sm">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.forum_allow_external_links}
                                onChange={(e) => settingsForm.setData('forum_allow_external_links', e.target.checked)}
                                className="h-4 w-4 rounded border-border"
                            />
                            <span>Allow external link URLs in forum posts</span>
                        </label>

                        <div>
                            <Label htmlFor="auto_hide_threshold">Auto-hide spam after N unique flags (0 = manual moderation only)</Label>
                            <Input
                                id="auto_hide_threshold"
                                type="number"
                                min={0}
                                max={50}
                                value={settingsForm.data.forum_auto_hide_flags_threshold}
                                onChange={(e) => settingsForm.setData('forum_auto_hide_flags_threshold', Number(e.target.value))}
                                className="max-w-[160px]"
                            />
                        </div>

                        <div>
                            <Label htmlFor="blocked_keywords">Blocked spam keywords (comma or newline separated)</Label>
                            <Textarea
                                id="blocked_keywords"
                                rows={4}
                                value={settingsForm.data.forum_blocked_keywords}
                                onChange={(e) => settingsForm.setData('forum_blocked_keywords', e.target.value)}
                                placeholder="casino, crypto giveaway, buy followers..."
                            />
                        </div>

                        <Button type="submit" disabled={settingsForm.processing}>
                            {settingsForm.processing ? 'Saving...' : 'Save Forum Settings'}
                        </Button>
                    </form>
                </Card>
            )}
        </AdminLayout>
    );
}
