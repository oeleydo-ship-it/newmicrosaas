import { formatDate } from '@/lib/format';
import { Button } from '@/Components/ui/Button';
import { Input, Label, Textarea } from '@/Components/ui/Input';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, History, MessageSquare, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

export interface ChangelogEntry {
    id: number;
    version: string | null;
    title: string;
    body: string;
    author: string;
    created_at: string | null;
    can_delete: boolean;
}

export interface LinkedForumComment {
    id: number;
    parent_id: number | null;
    body: string;
    score: number;
    author: string;
    author_username: string | null;
    created_at: string | null;
    replies: LinkedForumComment[];
}

export interface LinkedForumThread {
    id: number;
    slug: string;
    title: string;
    score: number;
    comments_count: number;
    is_locked: boolean;
    topic: { name: string; slug: string } | null;
    url: string;
    reply_url: string;
    comments: LinkedForumComment[];
}

export function ProductChangelogsPanel({
    productSlug,
    changelogs,
    canPost,
}: {
    productSlug: string;
    changelogs: ChangelogEntry[];
    canPost: boolean;
}) {
    const [showForm, setShowForm] = useState(false);
    const form = useForm({ version: '', title: '', body: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/products/${productSlug}/changelogs`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setShowForm(false);
            },
        });
    };

    const remove = (id: number) => {
        if (!window.confirm('Delete this changelog entry?')) return;
        router.delete(`/product-changelogs/${id}`, { preserveScroll: true });
    };

    return (
        <section aria-label="Changelog and Updates" className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold text-foreground">Changelog &amp; Build-in-Public Updates</h2>
                    <p className="text-xs text-muted-foreground">
                        Product releases, milestones, and improvements posted by the founder.
                    </p>
                </div>
                {canPost && (
                    <Button type="button" size="sm" variant="secondary" onClick={() => setShowForm((v) => !v)}>
                        <Plus className="mr-1 h-3.5 w-3.5" />
                        {showForm ? 'Cancel' : 'Post update'}
                    </Button>
                )}
            </div>

            {canPost && showForm && (
                <form onSubmit={submit} className="space-y-3 rounded-xl border border-border bg-surface p-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <div>
                            <Label htmlFor="cl-version">Version (optional)</Label>
                            <Input
                                id="cl-version"
                                value={form.data.version}
                                onChange={(e) => form.setData('version', e.target.value)}
                                placeholder="e.g. v1.4.0"
                                maxLength={40}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="cl-title">Update title</Label>
                            <Input
                                id="cl-title"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                placeholder="What did you ship?"
                                required
                                maxLength={180}
                            />
                            {form.errors.title && <p className="mt-1 text-xs text-destructive">{form.errors.title}</p>}
                        </div>
                    </div>
                    <div>
                        <Label htmlFor="cl-body">Details</Label>
                        <Textarea
                            id="cl-body"
                            rows={4}
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            placeholder="Share what changed, why it matters, and what's next..."
                            required
                        />
                        {form.errors.body && <p className="mt-1 text-xs text-destructive">{form.errors.body}</p>}
                    </div>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? 'Publishing...' : 'Publish changelog update'}
                    </Button>
                </form>
            )}

            {changelogs.length === 0 ? (
                <div className="rounded-xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted-foreground">
                    <History className="mx-auto mb-2 h-5 w-5 opacity-60" />
                    No changelog updates posted yet.
                </div>
            ) : (
                <ol className="space-y-3">
                    {changelogs.map((entry) => (
                        <li key={entry.id} className="rounded-xl border border-border bg-surface p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    {entry.version && (
                                        <span className="rounded-full bg-primary-soft px-2.5 py-0.5 font-mono text-xs font-semibold text-primary">
                                            {entry.version}
                                        </span>
                                    )}
                                    <h3 className="text-sm font-semibold text-foreground">{entry.title}</h3>
                                </div>
                                {entry.can_delete && (
                                    <button
                                        type="button"
                                        onClick={() => remove(entry.id)}
                                        aria-label="Delete changelog entry"
                                        className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-destructive"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                            <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-foreground/85">{entry.body}</p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Posted by {entry.author}
                                {entry.created_at ? ` · ${formatDate(entry.created_at)}` : ''}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

function ForumCommentRow({ comment, depth = 0 }: { comment: LinkedForumComment; depth?: number }) {
    return (
        <div className={depth > 0 ? 'mt-2 border-l-2 border-border pl-3' : ''}>
            <div className="rounded-lg border border-border bg-background/60 p-3">
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    {comment.author_username ? (
                        <Link href={`/u/${comment.author_username}`} className="font-semibold text-foreground hover:underline">
                            u/{comment.author_username}
                        </Link>
                    ) : (
                        <span className="font-semibold text-foreground">{comment.author}</span>
                    )}
                    {comment.created_at && <span>· {formatDate(comment.created_at)}</span>}
                    <span>· {comment.score} pts</span>
                </div>
                <p className="mt-1.5 whitespace-pre-line text-sm text-foreground/90">{comment.body}</p>
            </div>
            {comment.replies.map((r) => (
                <ForumCommentRow key={r.id} comment={r} depth={depth + 1} />
            ))}
        </div>
    );
}

export function LinkedForumDiscussion({ thread }: { thread: LinkedForumThread }) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const form = useForm({ body: '' });

    const submitReply = (e: FormEvent) => {
        e.preventDefault();
        form.post(thread.reply_url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <section aria-labelledby="linked-forum-heading" className="rounded-xl border border-border bg-surface p-5">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                <div className="flex items-center gap-2">
                    <MessageSquare className="h-4 w-4 text-primary" aria-hidden="true" />
                    <div>
                        <h2 id="linked-forum-heading" className="text-sm font-semibold text-foreground">
                            Community Forum Launch Thread ({thread.comments_count})
                        </h2>
                        <p className="text-xs text-muted-foreground">{thread.title}</p>
                    </div>
                </div>
                <Link
                    href={thread.url}
                    className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                >
                    Open in Forum
                    <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
            </div>

            {!thread.is_locked && (
                auth?.user ? (
                    <form onSubmit={submitReply} className="mb-5 space-y-2">
                        <Textarea
                            rows={2}
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            placeholder="Reply directly to the linked community forum thread..."
                            required
                        />
                        {form.errors.body && <p className="text-xs text-destructive">{form.errors.body}</p>}
                        <Button type="submit" size="sm" disabled={form.processing}>
                            {form.processing ? 'Posting...' : 'Post Forum Reply'}
                        </Button>
                    </form>
                ) : (
                    <p className="mb-4 text-xs text-muted-foreground">
                        <Link href="/login" className="font-medium text-primary hover:underline">
                            Log in
                        </Link>{' '}
                        to join the community forum discussion inline.
                    </p>
                )
            )}

            {thread.comments.length === 0 ? (
                <p className="text-xs text-muted-foreground">No forum replies yet. Start the discussion above!</p>
            ) : (
                <div className="space-y-2.5">
                    {thread.comments.map((c) => (
                        <ForumCommentRow key={c.id} comment={c} />
                    ))}
                </div>
            )}
        </section>
    );
}
