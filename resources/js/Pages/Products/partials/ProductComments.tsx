import { Link, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { ArrowUp, Check, MessageSquare, Share2, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

export interface ProductCommentNode {
    id: number;
    parent_id: number | null;
    body: string;
    upvotes_count: number;
    viewer_upvoted: boolean;
    author: string;
    author_username: string | null;
    is_maker: boolean;
    created_at: string | null;
    can_delete: boolean;
    replies: ProductCommentNode[];
}

function relativeDate(iso: string | null): string {
    if (!iso) return '';
    const diffMs = Date.now() - new Date(iso).getTime();
    const mins = Math.max(1, Math.floor(diffMs / 60000));
    if (mins < 60) return `${mins}m ago`;
    const hours = Math.floor(mins / 60);
    if (hours < 24) return `${hours}h ago`;
    const days = Math.floor(hours / 24);
    if (days < 30) return `${days}d ago`;
    return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function CommentThread({
    comment,
    productSlug,
    depth = 0,
}: {
    comment: ProductCommentNode;
    productSlug: string;
    depth?: number;
}) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [upvoted, setUpvoted] = useState(comment.viewer_upvoted);
    const [count, setCount] = useState(comment.upvotes_count);
    const [busy, setBusy] = useState(false);
    const [replying, setReplying] = useState(false);
    const [copied, setCopied] = useState(false);

    const replyForm = useForm({
        body: '',
        parent_id: comment.id,
    });

    const toggleUpvote = async () => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (busy) return;
        setBusy(true);
        try {
            const res = await axios.post<{ upvoted: boolean; upvotes_count: number }>(
                `/product-comments/${comment.id}/upvote`,
            );
            setUpvoted(res.data.upvoted);
            setCount(res.data.upvotes_count);
        } finally {
            setBusy(false);
        }
    };

    const submitReply = (e: FormEvent) => {
        e.preventDefault();
        replyForm.post(`/products/${productSlug}/comments`, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset('body');
                setReplying(false);
            },
        });
    };

    const shareComment = () => {
        if (typeof window !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(`${window.location.origin}/products/${productSlug}#comment-${comment.id}`);
            setCopied(true);
            setTimeout(() => setCopied(false), 1800);
        }
    };

    return (
        <div id={`comment-${comment.id}`} className={depth > 0 ? 'mt-5 border-l-2 border-border pl-5' : 'py-5'}>
            <div className="flex items-start gap-3">
                <div
                    aria-hidden="true"
                    className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-foreground"
                >
                    {comment.author.charAt(0).toUpperCase()}
                </div>

                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        {comment.author_username ? (
                            <Link
                                href={`/u/${comment.author_username}`}
                                className="font-semibold text-foreground hover:text-primary"
                            >
                                {comment.author}
                            </Link>
                        ) : (
                            <span className="font-semibold text-foreground">{comment.author}</span>
                        )}

                        {comment.is_maker && (
                            <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                Maker
                            </span>
                        )}

                        {comment.created_at && (
                            <span suppressHydrationWarning className="text-muted-foreground">{relativeDate(comment.created_at)}</span>
                        )}
                    </div>

                    <p className="mt-2 whitespace-pre-wrap text-[14px] leading-relaxed text-foreground/90">
                        {comment.body}
                    </p>

                    <div className="mt-3 flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={toggleUpvote}
                            className={`inline-flex items-center gap-1 font-medium transition-colors ${
                                upvoted ? 'text-primary' : 'hover:text-foreground'
                            }`}
                        >
                            <ArrowUp className="h-3.5 w-3.5" aria-hidden="true" />
                            Upvote{count > 0 ? ` (${count})` : ''}
                        </button>

                        {Boolean(auth?.user) && (
                            <button
                                type="button"
                                onClick={() => setReplying((v) => !v)}
                                className="inline-flex items-center gap-1 font-medium hover:text-foreground"
                            >
                                <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                Reply
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={shareComment}
                            className="inline-flex items-center gap-1 font-medium hover:text-foreground"
                        >
                            {copied ? (
                                <>
                                    <Check className="h-3.5 w-3.5 text-success" aria-hidden="true" />
                                    Copied
                                </>
                            ) : (
                                <>
                                    <Share2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    Share
                                </>
                            )}
                        </button>

                        {comment.can_delete && (
                            <button
                                type="button"
                                onClick={() => router.delete(`/product-comments/${comment.id}`, { preserveScroll: true })}
                                className="inline-flex items-center gap-1 font-medium text-destructive hover:underline"
                            >
                                <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                Delete
                            </button>
                        )}
                    </div>

                    {replying && (
                        <form onSubmit={submitReply} className="mt-3 space-y-2 rounded-xl border border-border bg-surface p-3">
                            <textarea
                                rows={3}
                                required
                                placeholder={`Reply to ${comment.author}...`}
                                value={replyForm.data.body}
                                onChange={(e) => replyForm.setData('body', e.target.value)}
                                className="w-full resize-none border-0 bg-transparent p-0 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-0"
                            />
                            {replyForm.errors.body && (
                                <p className="text-xs text-destructive">{replyForm.errors.body}</p>
                            )}
                            <div className="flex items-center justify-end gap-2 border-t border-border pt-2">
                                <button
                                    type="button"
                                    onClick={() => setReplying(false)}
                                    className="rounded-lg px-3 py-1.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={replyForm.processing}
                                    className="rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-primary-foreground hover:bg-primary-hover disabled:opacity-60"
                                >
                                    Post Reply
                                </button>
                            </div>
                        </form>
                    )}

                    {comment.replies.length > 0 && (
                        <div>
                            {comment.replies.map((reply) => (
                                <CommentThread
                                    key={reply.id}
                                    comment={reply}
                                    productSlug={productSlug}
                                    depth={depth + 1}
                                />
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

export function ProductComments({
    productSlug,
    comments,
}: {
    productSlug: string;
    comments: ProductCommentNode[];
}) {
    const { auth } = usePage().props as unknown as { auth?: { user?: { name?: string } } };
    const form = useForm({ body: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/products/${productSlug}/comments`, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    return (
        <section id="comments" aria-labelledby="comments-heading" className="pt-2">
            <h2 id="comments-heading" className="sr-only">
                Comments &amp; Discussion
            </h2>

            {/* Composer Box matching the reference screenshot */}
            <div className="rounded-xl border border-border bg-surface p-4">
                {auth?.user ? (
                    <form onSubmit={submit}>
                        <textarea
                            rows={3}
                            required
                            placeholder="What do you think?"
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            className="w-full resize-none border-0 bg-transparent p-0 text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-0"
                        />
                        {form.errors.body && <p className="mt-1 text-xs text-destructive">{form.errors.body}</p>}
                        <div className="mt-3 flex items-center justify-between border-t border-border pt-3">
                            <span className="text-xs text-muted-foreground">
                                Commenting as <strong className="font-medium text-foreground">{auth.user.name}</strong>
                            </span>
                            <button
                                type="submit"
                                disabled={form.processing || form.data.body.trim().length < 2}
                                className="rounded-full bg-primary px-4 py-1.5 text-xs font-semibold text-primary-foreground transition-colors hover:bg-primary-hover disabled:opacity-50"
                            >
                                Comment
                            </button>
                        </div>
                    </form>
                ) : (
                    <div>
                        <p className="pb-6 text-sm text-muted-foreground">What do you think?</p>
                        <div className="flex items-center justify-end border-t border-border pt-3">
                            <Link
                                href="/login"
                                className="rounded-full border border-border bg-surface px-4 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            >
                                Login to comment
                            </Link>
                        </div>
                    </div>
                )}
            </div>

            {/* Threaded Comments List */}
            {comments.length === 0 ? (
                <p className="py-8 text-center text-sm text-muted-foreground">
                    No comments yet. Be the first to share your thoughts or ask the maker a question!
                </p>
            ) : (
                <div className="mt-2 divide-y divide-border">
                    {comments.map((comment) => (
                        <CommentThread key={comment.id} comment={comment} productSlug={productSlug} />
                    ))}
                </div>
            )}
        </section>
    );
}
