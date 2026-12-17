import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowBigDown,
    ArrowBigUp,
    ArrowLeft,
    ExternalLink,
    Flag,
    Lock,
    MessageSquare,
    Pencil,
    Pin,
    Reply,
    Trash2,
    Unlock,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ForumCommentNode {
    id: number;
    parent_id: number | null;
    body: string;
    score: number;
    viewer_vote: number;
    author: string;
    author_username: string | null;
    created_at: string | null;
    can_delete: boolean;
    replies: ForumCommentNode[];
}

interface PostDetail {
    id: number;
    title: string;
    slug: string;
    body: string;
    link_url: string | null;
    score: number;
    comments_count: number;
    is_pinned: boolean;
    is_locked: boolean;
    viewer_vote: number;
    created_at: string | null;
    topic: { name: string; slug: string } | null;
    author: string;
    author_username: string | null;
    product: { name: string; slug: string } | null;
    can_edit?: boolean;
    can_delete: boolean;
    can_moderate: boolean;
    viewer_flagged?: boolean;
}

interface Props {
    post: PostDetail;
    comments: ForumCommentNode[];
    allow_comments?: boolean;
    flag_reasons?: Record<string, string>;
}

function CommentItem({
    comment,
    postSlug,
    isLocked,
    allowComments,
    canModerate,
}: {
    comment: ForumCommentNode;
    postSlug: string;
    isLocked: boolean;
    allowComments: boolean;
    canModerate: boolean;
}) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [score, setScore] = useState(comment.score);
    const [vote, setVote] = useState(comment.viewer_vote);
    const [busy, setBusy] = useState(false);
    const [replying, setReplying] = useState(false);
    const [flagged, setFlagged] = useState(false);

    const replyForm = useForm({
        body: '',
        parent_id: comment.id,
    });

    const castVote = async (next: 1 | -1) => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (busy) return;
        const target = vote === next ? 0 : next;
        setBusy(true);
        try {
            const res = await axios.post<{ vote: number; score: number }>(`/forum/comments/${comment.id}/vote`, {
                value: target,
            });
            setVote(res.data.vote);
            setScore(res.data.score);
        } finally {
            setBusy(false);
        }
    };

    const submitReply = (e: FormEvent) => {
        e.preventDefault();
        replyForm.post(`/forum/${postSlug}/comments`, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset('body');
                setReplying(false);
            },
        });
    };

    const deleteComment = () => {
        router.delete(`/forum/comments/${comment.id}`, { preserveScroll: true });
    };

    const flagComment = () => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        router.post(
            `/forum/comments/${comment.id}/flag`,
            { reason: 'spam' },
            {
                preserveScroll: true,
                onSuccess: () => setFlagged(true),
            },
        );
    };

    return (
        <div className="border-l-2 border-border pl-4">
            <div className="mb-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                <span className="font-semibold text-foreground">
                    {comment.author_username ? (
                        <Link href={`/u/${comment.author_username}`} className="hover:underline">
                            u/{comment.author_username}
                        </Link>
                    ) : (
                        comment.author
                    )}
                </span>
                {comment.created_at && (
                    <>
                        <span>•</span>
                        <time dateTime={comment.created_at}>{new Date(comment.created_at).toLocaleString()}</time>
                    </>
                )}
            </div>

            <p className="whitespace-pre-wrap text-sm leading-relaxed text-foreground">{comment.body}</p>

            <div className="mt-2 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                <div className="inline-flex items-center gap-1">
                    <button
                        type="button"
                        aria-label="Upvote comment"
                        disabled={busy}
                        onClick={() => castVote(1)}
                        className={`rounded p-0.5 ${vote === 1 ? 'text-primary' : 'hover:text-foreground'}`}
                    >
                        <ArrowBigUp className={`h-4 w-4 ${vote === 1 ? 'fill-current' : ''}`} />
                    </button>
                    <span className="font-semibold tabular-nums">{score}</span>
                    <button
                        type="button"
                        aria-label="Downvote comment"
                        disabled={busy}
                        onClick={() => castVote(-1)}
                        className={`rounded p-0.5 ${vote === -1 ? 'text-destructive' : 'hover:text-foreground'}`}
                    >
                        <ArrowBigDown className={`h-4 w-4 ${vote === -1 ? 'fill-current' : ''}`} />
                    </button>
                </div>

                {((!isLocked && allowComments) || canModerate) && Boolean(auth?.user) && (
                    <button
                        type="button"
                        onClick={() => setReplying((v) => !v)}
                        className="inline-flex items-center gap-1 font-medium hover:text-foreground"
                    >
                        <Reply className="h-3.5 w-3.5" aria-hidden="true" />
                        Reply
                    </button>
                )}

                {Boolean(auth?.user) && (
                    <button
                        type="button"
                        onClick={flagComment}
                        disabled={flagged}
                        className="inline-flex items-center gap-1 font-medium hover:text-destructive disabled:opacity-60"
                    >
                        <Flag className="h-3.5 w-3.5" aria-hidden="true" />
                        {flagged ? 'Reported' : 'Report spam'}
                    </button>
                )}

                {comment.can_delete && (
                    <button
                        type="button"
                        onClick={deleteComment}
                        className="inline-flex items-center gap-1 font-medium text-destructive hover:underline"
                    >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                        Delete
                    </button>
                )}
            </div>

            {replying && (
                <form onSubmit={submitReply} className="mt-3 space-y-2">
                    <textarea
                        rows={3}
                        required
                        placeholder="Write a reply..."
                        value={replyForm.data.body}
                        onChange={(e) => replyForm.setData('body', e.target.value)}
                        className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                    />
                    <div className="flex items-center gap-2">
                        <Button type="submit" size="sm" disabled={replyForm.processing}>
                            Post Reply
                        </Button>
                        <Button type="button" variant="secondary" size="sm" onClick={() => setReplying(false)}>
                            Cancel
                        </Button>
                    </div>
                </form>
            )}

            {comment.replies.length > 0 && (
                <div className="mt-4 space-y-4">
                    {comment.replies.map((reply) => (
                        <CommentItem
                            key={reply.id}
                            comment={reply}
                            postSlug={postSlug}
                            isLocked={isLocked}
                            allowComments={allowComments}
                            canModerate={canModerate}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

export default function ForumShow({
    post,
    comments,
    allow_comments = true,
    flag_reasons = {
        spam: 'Spam / scam',
        self_promotion: 'Excessive self-promotion',
        harassment: 'Harassment or abuse',
        off_topic: 'Off-topic',
        other: 'Other',
    },
}: Props) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [score, setScore] = useState(post.score);
    const [vote, setVote] = useState(post.viewer_vote);
    const [busy, setBusy] = useState(false);
    const [showFlagForm, setShowFlagForm] = useState(false);
    const [postFlagged, setPostFlagged] = useState(Boolean(post.viewer_flagged));

    const commentForm = useForm({ body: '' });
    const flagForm = useForm({
        reason: 'spam',
        details: '',
    });

    const castPostVote = async (next: 1 | -1) => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (busy) return;
        const target = vote === next ? 0 : next;
        setBusy(true);
        try {
            const res = await axios.post<{ vote: number; score: number }>(`/forum/${post.slug}/vote`, { value: target });
            setVote(res.data.vote);
            setScore(res.data.score);
        } finally {
            setBusy(false);
        }
    };

    const submitComment = (e: FormEvent) => {
        e.preventDefault();
        commentForm.post(`/forum/${post.slug}/comments`, {
            preserveScroll: true,
            onSuccess: () => commentForm.reset('body'),
        });
    };

    const submitFlag = (e: FormEvent) => {
        e.preventDefault();
        flagForm.post(`/forum/${post.slug}/flag`, {
            preserveScroll: true,
            onSuccess: () => {
                setPostFlagged(true);
                setShowFlagForm(false);
                flagForm.reset('details');
            },
        });
    };

    return (
        <PublicLayout>
            <Head title={`${post.title} — Community Forum`} />

            <div className="mx-auto w-full max-w-[1440px] px-4 py-8 sm:px-6 lg:px-8 xl:px-10">
                <Link
                    href={post.topic ? `/forum/t/${post.topic.slug}` : '/forum'}
                    className="mb-4 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                    Back to {post.topic ? `t/${post.topic.slug}` : 'Forum'}
                </Link>

                <Card className="mb-6 flex gap-4 p-6">
                    <div className="flex flex-col items-center gap-1 rounded-lg bg-muted/40 px-2 py-3">
                        <button
                            type="button"
                            aria-label="Upvote post"
                            disabled={busy}
                            onClick={() => castPostVote(1)}
                            className={`rounded p-1 ${vote === 1 ? 'text-primary' : 'text-muted-foreground hover:text-foreground'}`}
                        >
                            <ArrowBigUp className={`h-6 w-6 ${vote === 1 ? 'fill-current' : ''}`} />
                        </button>
                        <span className="text-sm font-bold tabular-nums">{score}</span>
                        <button
                            type="button"
                            aria-label="Downvote post"
                            disabled={busy}
                            onClick={() => castPostVote(-1)}
                            className={`rounded p-1 ${vote === -1 ? 'text-destructive' : 'text-muted-foreground hover:text-foreground'}`}
                        >
                            <ArrowBigDown className={`h-6 w-6 ${vote === -1 ? 'fill-current' : ''}`} />
                        </button>
                    </div>

                    <div className="min-w-0 flex-1">
                        <div className="mb-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            {post.topic && (
                                <Link href={`/forum/t/${post.topic.slug}`} className="font-semibold text-foreground hover:underline">
                                    t/{post.topic.slug}
                                </Link>
                            )}
                            <span>•</span>
                            <span>
                                Posted by{' '}
                                {post.author_username ? (
                                    <Link href={`/u/${post.author_username}`} className="hover:underline">
                                        u/{post.author_username}
                                    </Link>
                                ) : (
                                    post.author
                                )}
                            </span>
                            {post.created_at && (
                                <>
                                    <span>•</span>
                                    <time dateTime={post.created_at}>{new Date(post.created_at).toLocaleString()}</time>
                                </>
                            )}
                            {post.is_pinned && <Badge variant="default">Pinned</Badge>}
                            {post.is_locked && <Badge variant="default">Locked</Badge>}
                        </div>

                        <h1 className="text-xl font-bold tracking-tight sm:text-2xl">{post.title}</h1>

                        <div className="mt-4 whitespace-pre-wrap text-sm leading-relaxed text-foreground">{post.body}</div>

                        <div className="mt-5 flex flex-wrap items-center gap-3 border-t border-border pt-4 text-xs">
                            <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                                <MessageSquare className="h-4 w-4" aria-hidden="true" />
                                {post.comments_count} {post.comments_count === 1 ? 'comment' : 'comments'}
                            </span>

                            {post.product && (
                                <Link
                                    href={`/products/${post.product.slug}`}
                                    className="rounded-full bg-primary/10 px-3 py-1 font-medium text-primary hover:bg-primary/20"
                                >
                                    View product: {post.product.name}
                                </Link>
                            )}

                            {post.link_url && (
                                <a
                                    href={post.link_url}
                                    target="_blank"
                                    rel="noopener noreferrer nofollow"
                                    className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                >
                                    <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                    Open link
                                </a>
                            )}

                            <div className="ml-auto flex flex-wrap items-center gap-2">
                                {post.can_moderate && (
                                    <>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/forum/${post.slug}/pin`, {}, { preserveScroll: true })}
                                        >
                                            <Pin className="h-3.5 w-3.5" aria-hidden="true" />
                                            {post.is_pinned ? 'Unpin' : 'Pin'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/forum/${post.slug}/lock`, {}, { preserveScroll: true })}
                                        >
                                            {post.is_locked ? (
                                                <>
                                                    <Unlock className="h-3.5 w-3.5" aria-hidden="true" /> Unlock
                                                </>
                                            ) : (
                                                <>
                                                    <Lock className="h-3.5 w-3.5" aria-hidden="true" /> Lock
                                                </>
                                            )}
                                        </Button>
                                    </>
                                )}
                                {post.can_edit && (
                                    <Link
                                        href={`/forum/${post.slug}/edit`}
                                        className="inline-flex h-8 items-center gap-1.5 rounded-md border border-border bg-background px-2.5 text-xs font-medium text-foreground hover:bg-muted"
                                    >
                                        <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                                        Edit
                                    </Link>
                                )}
                                {Boolean(auth?.user) && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        disabled={postFlagged}
                                        onClick={() => setShowFlagForm((v) => !v)}
                                    >
                                        <Flag className="h-3.5 w-3.5" aria-hidden="true" />
                                        {postFlagged ? 'Reported' : 'Report'}
                                    </Button>
                                )}
                                {post.can_delete && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        onClick={() => router.delete(`/forum/${post.slug}`)}
                                    >
                                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                        Delete
                                    </Button>
                                )}
                            </div>
                        </div>

                        {showFlagForm && !postFlagged && (
                            <form
                                onSubmit={submitFlag}
                                className="mt-4 space-y-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3.5"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <p className="text-xs font-semibold text-foreground">
                                        Report this post to moderators
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => setShowFlagForm(false)}
                                        className="text-xs text-muted-foreground hover:text-foreground"
                                    >
                                        Cancel
                                    </button>
                                </div>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    <select
                                        value={flagForm.data.reason}
                                        onChange={(e) => flagForm.setData('reason', e.target.value)}
                                        className="rounded-md border border-border bg-background px-2.5 py-1.5 text-xs"
                                    >
                                        {Object.entries(flag_reasons).map(([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        placeholder="Optional details (e.g. spam link)"
                                        value={flagForm.data.details}
                                        onChange={(e) => flagForm.setData('details', e.target.value)}
                                        className="rounded-md border border-border bg-background px-2.5 py-1.5 text-xs"
                                    />
                                </div>
                                <div className="flex items-center gap-2">
                                    <Button type="submit" size="sm" disabled={flagForm.processing}>
                                        Submit report
                                    </Button>
                                    <span className="text-[11px] text-muted-foreground">
                                        Posts with multiple spam flags are automatically hidden for review.
                                    </span>
                                </div>
                            </form>
                        )}
                    </div>
                </Card>

                {/* Comment composer */}
                <Card className="mb-6 p-5">
                    {post.is_locked && !post.can_moderate ? (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Lock className="h-4 w-4" aria-hidden="true" />
                            This discussion has been locked by a moderator. New comments are disabled.
                        </p>
                    ) : !allow_comments && !post.can_moderate ? (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Lock className="h-4 w-4" aria-hidden="true" />
                            New forum comments are currently disabled by site administrators.
                        </p>
                    ) : auth?.user ? (
                        <form onSubmit={submitComment} className="space-y-3">
                            <textarea
                                rows={3}
                                required
                                placeholder="Add a comment to the discussion..."
                                value={commentForm.data.body}
                                onChange={(e) => commentForm.setData('body', e.target.value)}
                                className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            />
                            {commentForm.errors.body && (
                                <p className="text-xs text-destructive">{commentForm.errors.body}</p>
                            )}
                            <Button type="submit" disabled={commentForm.processing}>
                                Post Comment
                            </Button>
                        </form>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            <Link href="/login" className="font-medium text-primary hover:underline">
                                Sign in
                            </Link>{' '}
                            to join the conversation.
                        </p>
                    )}
                </Card>

                {/* Threaded Comments */}
                <div className="space-y-5">
                    {comments.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No comments yet. Share your thoughts above!
                        </p>
                    ) : (
                        comments.map((comment) => (
                            <CommentItem
                                key={comment.id}
                                comment={comment}
                                postSlug={post.slug}
                                isLocked={post.is_locked}
                                allowComments={allow_comments}
                                canModerate={post.can_moderate}
                            />
                        ))
                    )}
                </div>
            </div>
        </PublicLayout>
    );
}
