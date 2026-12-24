import { formatDateTime } from '@/lib/format';
import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ExternalLink,
    Flag,
    Lock,
    MessageCircle,
    MoreHorizontal,
    Pencil,
    Pin,
    Plus,
    Trash2,
    Unlock,
} from 'lucide-react';
import { FormEvent, useEffect, useRef, useState } from 'react';
import {
    ForumLeftRail,
    ForumRightRail,
    ForumShell,
    ForumTopicItem,
    ForumVideo,
    formatCount,
    pillClass,
    PostImage,
    PostVideo,
    RichContent,
    SharePill,
    TopicAvatar,
    timeAgo,
    UserAvatar,
    VotePill,
} from './partials/ForumChrome';
import { isRichTextEmpty, RichTextEditor } from '@/Components/content/RichTextEditor';
import Breadcrumbs, { Crumb } from '@/Components/seo/Breadcrumbs';
import RelatedTopics, { RelatedLinks } from './partials/RelatedTopics';

interface ForumCommentNode {
    id: number;
    parent_id: number | null;
    body_html: string;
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
    body_html: string;
    link_url: string | null;
    image_url: string | null;
    video: ForumVideo | null;
    score: number;
    comments_count: number;
    is_pinned: boolean;
    is_locked: boolean;
    is_automated?: boolean;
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
    comment_sort?: CommentSort;
    topics?: ForumTopicItem[];
    allow_comments?: boolean;
    flag_reasons?: Record<string, string>;
    related?: RelatedLinks;
    seo?: { title?: string; breadcrumbs?: Crumb[] };
}

type CommentSort = 'best' | 'new' | 'old';

const COMMENT_SORTS: { key: CommentSort; label: string }[] = [
    { key: 'best', label: 'Best' },
    { key: 'new', label: 'New' },
    { key: 'old', label: 'Old' },
];

function CommentSortTabs({ slug, active }: { slug: string; active: CommentSort }) {
    return (
        <div className="flex items-center gap-2 text-xs" role="group" aria-label="Sort comments">
            <span className="font-semibold text-muted-foreground">Sort by:</span>
            {COMMENT_SORTS.map((opt) => (
                <Link
                    key={opt.key}
                    href={`/forum/${slug}`}
                    data={opt.key === 'best' ? {} : { comments: opt.key }}
                    only={['comments', 'comment_sort']}
                    preserveScroll
                    preserveState
                    replace
                    aria-current={active === opt.key ? 'true' : undefined}
                    className={`inline-flex h-7 items-center rounded-full px-3 font-semibold transition-colors ${
                        active === opt.key ? 'bg-foreground text-background' : 'bg-muted text-foreground hover:bg-foreground/10'
                    }`}
                >
                    {opt.label}
                </Link>
            ))}
        </div>
    );
}

const textBtn =
    'inline-flex h-8 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-60';

function Composer({
    placeholder,
    submitLabel,
    value,
    onChange,
    onSubmit,
    onCancel,
    processing,
    error,
    autoFocus = false,
}: {
    placeholder: string;
    submitLabel: string;
    value: string;
    onChange: (v: string) => void;
    onSubmit: (e: FormEvent) => void;
    onCancel?: () => void;
    processing: boolean;
    error?: string;
    autoFocus?: boolean;
}) {
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                if (!isRichTextEmpty(value)) onSubmit(e);
            }}
            className="overflow-hidden rounded-2xl border border-border bg-background transition-colors focus-within:border-foreground/40"
        >
            <RichTextEditor
                variant="compact"
                value={value}
                onChange={onChange}
                placeholder={placeholder}
                ariaLabel={placeholder}
                minHeightClass="min-h-[88px]"
                allowSource={false}
                autoFocus={autoFocus}
                className="rounded-none border-0 bg-transparent"
            />
            {error && <p className="px-4 pt-1 text-xs text-destructive">{error}</p>}
            <div className="flex items-center justify-end gap-2 px-2 pb-2 pt-1">
                {onCancel && (
                    <button type="button" onClick={onCancel} className="h-8 rounded-full bg-muted px-3 text-xs font-semibold hover:bg-foreground/10">
                        Cancel
                    </button>
                )}
                <button
                    type="submit"
                    disabled={processing || isRichTextEmpty(value)}
                    className="h-8 rounded-full bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                >
                    {submitLabel}
                </button>
            </div>
        </form>
    );
}

function CommentItem({
    comment,
    postSlug,
    postAuthor,
    canReply,
}: {
    comment: ForumCommentNode;
    postSlug: string;
    postAuthor: string | null;
    canReply: boolean;
}) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [replying, setReplying] = useState(false);
    const [flagged, setFlagged] = useState(false);
    const [collapsed, setCollapsed] = useState(false);

    const replyForm = useForm({ body: '', parent_id: comment.id });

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

    const flagComment = () => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        router.post(`/forum/comments/${comment.id}/flag`, { reason: 'spam' }, { preserveScroll: true, onSuccess: () => setFlagged(true) });
    };

    const displayName = comment.author_username ? `u/${comment.author_username}` : comment.author;
    const isOp = postAuthor !== null && comment.author_username === postAuthor;

    return (
        <div className="relative" id={`comment-${comment.id}`}>
            <div className="flex items-center gap-2 text-xs">
                <UserAvatar name={displayName} />
                {comment.author_username ? (
                    <Link href={`/u/${comment.author_username}`} className="font-semibold text-foreground hover:underline">
                        {displayName}
                    </Link>
                ) : (
                    <span className="font-semibold text-foreground">{displayName}</span>
                )}
                {isOp && <span className="font-bold text-sky-600 dark:text-sky-400">OP</span>}
                {comment.created_at && (
                    <>
                        <span className="text-muted-foreground" aria-hidden="true">•</span>
                        <time suppressHydrationWarning dateTime={comment.created_at} title={formatDateTime(comment.created_at)} className="text-muted-foreground">
                            {timeAgo(comment.created_at)}
                        </time>
                    </>
                )}
            </div>

            {/* Thread line + collapse toggle sit in the gutter under the avatar */}
            <div className="flex">
                <div className="flex w-7 shrink-0 justify-center">
                    <button
                        type="button"
                        onClick={() => setCollapsed((v) => !v)}
                        aria-label={collapsed ? 'Expand thread' : 'Collapse thread'}
                        aria-expanded={!collapsed}
                        className="group relative flex w-full justify-center"
                    >
                        {collapsed ? (
                            <span className="mt-1 inline-flex h-5 w-5 items-center justify-center rounded-full border border-border bg-background text-muted-foreground group-hover:text-foreground">
                                <Plus className="h-3 w-3" aria-hidden="true" />
                            </span>
                        ) : (
                            <span className="h-full w-px bg-border group-hover:w-0.5 group-hover:bg-foreground/50" />
                        )}
                    </button>
                </div>

                <div className="min-w-0 flex-1 pl-2">
                    {collapsed ? (
                        <button type="button" onClick={() => setCollapsed(false)} className="py-1 text-xs text-muted-foreground hover:underline">
                            {comment.replies.length > 0 ? `${comment.replies.length + 1} comments hidden` : 'Comment hidden'}
                        </button>
                    ) : (
                        <>
                            <RichContent html={comment.body_html} className="pt-1 text-sm leading-relaxed text-foreground" />

                            <div className="-ml-2 mt-1 flex flex-wrap items-center gap-0.5">
                                <VotePill
                                    url={`/forum/comments/${comment.id}/vote`}
                                    initialScore={comment.score}
                                    initialVote={comment.viewer_vote}
                                    variant="plain"
                                    label="comment"
                                />
                                {canReply && Boolean(auth?.user) && (
                                    <button type="button" onClick={() => setReplying((v) => !v)} className={textBtn}>
                                        <MessageCircle className="h-4 w-4" aria-hidden="true" />
                                        Reply
                                    </button>
                                )}
                                {Boolean(auth?.user) && (
                                    <button type="button" onClick={flagComment} disabled={flagged} className={textBtn}>
                                        <Flag className="h-3.5 w-3.5" aria-hidden="true" />
                                        {flagged ? 'Reported' : 'Report'}
                                    </button>
                                )}
                                {comment.can_delete && (
                                    <button
                                        type="button"
                                        onClick={() => router.delete(`/forum/comments/${comment.id}`, { preserveScroll: true })}
                                        className={`${textBtn} hover:text-destructive`}
                                    >
                                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                        Delete
                                    </button>
                                )}
                            </div>

                            {replying && (
                                <div className="mt-2">
                                    <Composer
                                        autoFocus
                                        placeholder={`Reply to ${displayName}…`}
                                        submitLabel="Reply"
                                        value={replyForm.data.body}
                                        onChange={(v) => replyForm.setData('body', v)}
                                        onSubmit={submitReply}
                                        onCancel={() => setReplying(false)}
                                        processing={replyForm.processing}
                                        error={replyForm.errors.body}
                                    />
                                </div>
                            )}

                            {comment.replies.length > 0 && (
                                <div className="mt-3 space-y-4">
                                    {comment.replies.map((reply) => (
                                        <CommentItem
                                            key={reply.id}
                                            comment={reply}
                                            postSlug={postSlug}
                                            postAuthor={postAuthor}
                                            canReply={canReply}
                                        />
                                    ))}
                                </div>
                            )}
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}

function OverflowMenu({ children }: { children: React.ReactNode }) {
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;
        const close = (e: MouseEvent) => {
            if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
        };
        const esc = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', esc);
        };
    }, [open]);

    return (
        <div className="relative" ref={ref}>
            <button
                type="button"
                aria-label="More options"
                aria-haspopup="menu"
                aria-expanded={open}
                onClick={() => setOpen((v) => !v)}
                className="inline-flex h-8 w-8 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
            >
                <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
            </button>
            {open && (
                <div
                    role="menu"
                    onClick={() => setOpen(false)}
                    className="absolute right-0 z-20 mt-1 w-44 overflow-hidden rounded-xl border border-border bg-surface py-1 shadow-lg"
                >
                    {children}
                </div>
            )}
        </div>
    );
}

const menuItem = 'flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm hover:bg-muted';

export default function ForumShow({
    post,
    comments,
    comment_sort = 'best',
    topics = [],
    allow_comments = true,
    related,
    seo,
    flag_reasons = {
        spam: 'Spam / scam',
        self_promotion: 'Excessive self-promotion',
        harassment: 'Harassment or abuse',
        off_topic: 'Off-topic',
        other: 'Other',
    },
}: Props) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [showFlagForm, setShowFlagForm] = useState(false);
    const [postFlagged, setPostFlagged] = useState(Boolean(post.viewer_flagged));
    const [composerOpen, setComposerOpen] = useState(false);

    const commentForm = useForm({ body: '' });
    const flagForm = useForm({ reason: 'spam', details: '' });

    const canReply = (!post.is_locked && allow_comments) || post.can_moderate;
    const hasMenu = post.can_moderate || post.can_edit || post.can_delete || Boolean(auth?.user);
    const activeTopic = post.topic ? (topics.find((t) => t.slug === post.topic!.slug) ?? null) : null;
    const authorLabel = post.author_username ? `u/${post.author_username}` : post.author;

    const submitComment = (e: FormEvent) => {
        e.preventDefault();
        commentForm.post(`/forum/${post.slug}/comments`, {
            preserveScroll: true,
            onSuccess: () => {
                commentForm.reset('body');
                setComposerOpen(false);
            },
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

    const goBack = () => {
        if (window.history.length > 1) window.history.back();
        else router.visit(post.topic ? `/forum/t/${post.topic.slug}` : '/forum');
    };

    return (
        <PublicLayout>
            <Head title={seo?.title ?? post.title} />

            <ForumShell
                left={<ForumLeftRail topics={topics} activeSlug={post.topic?.slug} sort={null} />}
                right={
                    <>
                        {related && <RelatedTopics related={related} className="mt-4" />}
                        <ForumRightRail topics={topics} activeTopic={activeTopic} />
                    </>
                }
            >
                <Breadcrumbs items={seo?.breadcrumbs} className="mb-3 px-1" />
                <article className="px-1">
                    {/* Header row */}
                    <div className="flex items-start gap-2">
                        <button
                            type="button"
                            onClick={goBack}
                            aria-label="Go back"
                            className="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted hover:bg-foreground/10"
                        >
                            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                        </button>
                        <div className="flex min-w-0 flex-1 items-center gap-2">
                            {post.topic && <TopicAvatar slug={post.topic.slug} size="md" />}
                            <div className="min-w-0 text-xs leading-tight">
                                <div className="flex flex-wrap items-center gap-x-1.5">
                                    {post.topic && (
                                        <Link href={`/forum/t/${post.topic.slug}`} className="font-semibold text-foreground hover:underline">
                                            t/{post.topic.slug}
                                        </Link>
                                    )}
                                    {post.created_at && (
                                        <>
                                            <span className="text-muted-foreground" aria-hidden="true">•</span>
                                            <time
                                                suppressHydrationWarning
                                                dateTime={post.created_at}
                                                title={formatDateTime(post.created_at)}
                                                className="text-muted-foreground"
                                            >
                                                {timeAgo(post.created_at)}
                                            </time>
                                        </>
                                    )}
                                </div>
                                {post.author_username ? (
                                    <Link href={`/u/${post.author_username}`} className="text-muted-foreground hover:underline">
                                        {authorLabel}
                                    </Link>
                                ) : (
                                    <span className="text-muted-foreground">{authorLabel}</span>
                                )}
                            </div>
                        </div>

                        {hasMenu && (
                            <OverflowMenu>
                                {post.can_edit && (
                                    <Link href={`/forum/${post.slug}/edit`} className={menuItem} role="menuitem">
                                        <Pencil className="h-4 w-4" aria-hidden="true" /> Edit post
                                    </Link>
                                )}
                                {post.can_moderate && (
                                    <>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            className={menuItem}
                                            onClick={() => router.post(`/forum/${post.slug}/pin`, {}, { preserveScroll: true })}
                                        >
                                            <Pin className="h-4 w-4" aria-hidden="true" /> {post.is_pinned ? 'Unpin' : 'Pin'}
                                        </button>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            className={menuItem}
                                            onClick={() => router.post(`/forum/${post.slug}/lock`, {}, { preserveScroll: true })}
                                        >
                                            {post.is_locked ? (
                                                <Unlock className="h-4 w-4" aria-hidden="true" />
                                            ) : (
                                                <Lock className="h-4 w-4" aria-hidden="true" />
                                            )}
                                            {post.is_locked ? 'Unlock' : 'Lock'}
                                        </button>
                                    </>
                                )}
                                {Boolean(auth?.user) && (
                                    <button
                                        type="button"
                                        role="menuitem"
                                        disabled={postFlagged}
                                        className={`${menuItem} disabled:opacity-60`}
                                        onClick={() => setShowFlagForm(true)}
                                    >
                                        <Flag className="h-4 w-4" aria-hidden="true" /> {postFlagged ? 'Reported' : 'Report'}
                                    </button>
                                )}
                                {post.can_delete && (
                                    <button
                                        type="button"
                                        role="menuitem"
                                        className={`${menuItem} text-destructive`}
                                        onClick={() => {
                                            if (window.confirm('Delete this post? This cannot be undone.')) {
                                                router.delete(`/forum/${post.slug}`);
                                            }
                                        }}
                                    >
                                        <Trash2 className="h-4 w-4" aria-hidden="true" /> Delete
                                    </button>
                                )}
                            </OverflowMenu>
                        )}
                    </div>

                    <h1 className="mt-3 text-2xl font-bold leading-tight tracking-tight">{post.title}</h1>

                    {(post.is_pinned || post.is_locked || post.is_automated || post.product) && (
                        <div className="mt-2 flex flex-wrap items-center gap-1.5">
                            {post.is_pinned && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                                    <Pin className="h-3 w-3" aria-hidden="true" /> Pinned
                                </span>
                            )}
                            {post.is_locked && (
                                <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2 py-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300">
                                    <Lock className="h-3 w-3" aria-hidden="true" /> Locked
                                </span>
                            )}
                            {post.is_automated && (
                                <span title="Written with the help of AI and posted automatically" className="inline-flex rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">
                                    AI-assisted
                                </span>
                            )}
                            {post.product && (
                                <Link
                                    href={`/products/${post.product.slug}`}
                                    className="inline-flex rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary hover:bg-primary/20"
                                >
                                    Product: {post.product.name}
                                </Link>
                            )}
                        </div>
                    )}

                    {post.video && (
                        <div className="mt-4">
                            <PostVideo video={post.video} title={post.title} clickToPlay={false} />
                        </div>
                    )}

                    {post.image_url && (
                        <div className="mt-4">
                            <PostImage src={post.image_url} alt={post.title} />
                        </div>
                    )}

                    <RichContent html={post.body_html} className="mt-4 text-[15px] leading-7 text-foreground" />

                    {post.link_url && (
                        <a
                            href={post.link_url}
                            target="_blank"
                            rel="ugc nofollow noopener noreferrer"
                            className="mt-4 flex items-center justify-between gap-3 rounded-2xl border border-border px-4 py-3 text-sm hover:bg-muted/50"
                        >
                            <span className="min-w-0 truncate font-medium text-sky-600 dark:text-sky-400">
                                {post.link_url.replace(/^https?:\/\//, '')}
                            </span>
                            <ExternalLink className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        </a>
                    )}

                    {/* Action pills */}
                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <VotePill url={`/forum/${post.slug}/vote`} initialScore={post.score} initialVote={post.viewer_vote} />
                        <a href="#comments" className={pillClass}>
                            <MessageCircle className="h-4 w-4" aria-hidden="true" />
                            {formatCount(post.comments_count)}
                        </a>
                        <SharePill path={`/forum/${post.slug}`} />
                    </div>

                    {showFlagForm && !postFlagged && (
                        <form onSubmit={submitFlag} className="mt-4 space-y-3 rounded-2xl border border-destructive/30 bg-destructive/5 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-sm font-semibold">Report this post to moderators</p>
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
                                    className="rounded-lg border border-border bg-background px-2.5 py-1.5 text-sm"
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
                                    className="rounded-lg border border-border bg-background px-2.5 py-1.5 text-sm"
                                />
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="submit" size="sm" disabled={flagForm.processing}>
                                    Submit report
                                </Button>
                                <span className="text-[11px] text-muted-foreground">
                                    Posts with multiple spam flags are automatically hidden for review.
                                </span>
                            </div>
                        </form>
                    )}
                </article>

                {/* Comment composer */}
                <section id="comments" className="mt-6 scroll-mt-20 px-1">
                    {post.is_locked && !post.can_moderate ? (
                        <p className="flex items-center gap-2 rounded-2xl bg-muted/60 px-4 py-3 text-sm text-muted-foreground">
                            <Lock className="h-4 w-4" aria-hidden="true" />
                            This discussion has been locked by a moderator. New comments are disabled.
                        </p>
                    ) : !allow_comments && !post.can_moderate ? (
                        <p className="flex items-center gap-2 rounded-2xl bg-muted/60 px-4 py-3 text-sm text-muted-foreground">
                            <Lock className="h-4 w-4" aria-hidden="true" />
                            New forum comments are currently disabled by site administrators.
                        </p>
                    ) : auth?.user ? (
                        composerOpen ? (
                            <Composer
                                autoFocus
                                placeholder="What are your thoughts?"
                                submitLabel="Comment"
                                value={commentForm.data.body}
                                onChange={(v) => commentForm.setData('body', v)}
                                onSubmit={submitComment}
                                onCancel={() => setComposerOpen(false)}
                                processing={commentForm.processing}
                                error={commentForm.errors.body}
                            />
                        ) : (
                            <button
                                type="button"
                                onClick={() => setComposerOpen(true)}
                                className="flex h-11 w-full items-center rounded-full border border-border px-4 text-left text-sm text-muted-foreground hover:border-foreground/40"
                            >
                                Join the conversation
                            </button>
                        )
                    ) : (
                        <Link
                            href="/login"
                            className="flex h-11 w-full items-center rounded-full border border-border px-4 text-sm text-muted-foreground hover:border-foreground/40"
                        >
                            Sign in to join the conversation
                        </Link>
                    )}

                    {comments.length > 1 && (
                        <div className="mt-5">
                            <CommentSortTabs slug={post.slug} active={comment_sort} />
                        </div>
                    )}

                    <div className="mt-6 space-y-5">
                        {comments.length === 0 ? (
                            <div className="py-10 text-center">
                                <MessageCircle className="mx-auto h-8 w-8 text-muted-foreground" aria-hidden="true" />
                                <p className="mt-2 text-sm font-semibold">Be the first to comment</p>
                                <p className="text-sm text-muted-foreground">Nobody's responded to this post yet.</p>
                            </div>
                        ) : (
                            comments.map((comment) => (
                                <CommentItem
                                    key={comment.id}
                                    comment={comment}
                                    postSlug={post.slug}
                                    postAuthor={post.author_username}
                                    canReply={canReply}
                                />
                            ))
                        )}
                    </div>
                </section>

                {/* Below xl the right rail is hidden, so the same links follow the discussion. */}
                {related && <RelatedTopics related={related} className="mt-8 xl:hidden" />}
            </ForumShell>
        </PublicLayout>
    );
}
