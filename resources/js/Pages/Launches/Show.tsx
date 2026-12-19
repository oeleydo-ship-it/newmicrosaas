import { AdminFlash } from '@/Components/admin/AdminFlash';
import { LaunchUpvoteButton } from '@/Components/domain/LaunchUpvoteButton';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { useToast } from '@/Components/ui/Toast';
import PublicLayout from '@/Layouts/PublicLayout';
import { formatDate } from '@/lib/format';
import { PageProps } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Award, Calendar, ExternalLink, Flag, Heart, MessageSquare, Reply, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface CommentNode {
    id: number;
    parent_id: number | null;
    body: string;
    likes_count: number;
    viewer_liked: boolean;
    viewer_reported: boolean;
    can_delete: boolean;
    can_report: boolean;
    is_maker: boolean;
    author: string;
    author_username: string | null;
    created_at: string | null;
    replies?: CommentNode[];
}

interface Props {
    launch: {
        id: number;
        slug: string;
        status: string;
        tagline: string;
        description: string | null;
        launch_date: string;
        scheduled_at: string | null;
        activated_at: string | null;
        ends_at: string | null;
        votes_count: number;
        viewer_voted: boolean;
        comments_count: number;
        can_edit: boolean;
        ranking: { rank: number; votes: number; badge: string | null; badge_url: string | null } | null;
    };
    product: {
        id: number;
        name: string;
        slug: string;
        tagline: string | null;
        website_url: string | null;
        logo_url: string | null;
        votes_count: number;
        categories: { name: string; slug: string }[];
    };
    comments: CommentNode[];
    timezone: string;
}

const STATUS_LABELS: Record<string, string> = {
    draft: 'Draft',
    pending_approval: 'Pending approval',
    scheduled: 'Scheduled',
    live: 'Live',
    ended: 'Ended',
};

function xsrfToken(): string {
    const match = typeof document !== 'undefined' ? document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) : null;
    return match ? decodeURIComponent(match[1]) : '';
}

function CommentCard({
    comment,
    launchSlug,
    isReply = false,
}: {
    comment: CommentNode;
    launchSlug: string;
    isReply?: boolean;
}) {
    const { auth } = usePage<PageProps>().props;
    const { toast } = useToast();
    const [liked, setLiked] = useState(comment.viewer_liked);
    const [likes, setLikes] = useState(comment.likes_count);
    const [replying, setReplying] = useState(false);
    const [reporting, setReporting] = useState(false);
    const [reportReason, setReportReason] = useState('spam');
    const [reportDetails, setReportDetails] = useState('');

    const replyForm = useForm({ body: '', parent_id: comment.id });

    async function toggleLike() {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        const next = !liked;
        setLiked(next);
        setLikes((c) => Math.max(0, c + (next ? 1 : -1)));
        try {
            const res = await fetch(`/launch-comments/${comment.id}/like`, {
                method: next ? 'POST' : 'DELETE',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
            });
            if (!res.ok) throw new Error();
            const data = (await res.json()) as { liked: boolean; count: number };
            setLiked(data.liked);
            setLikes(data.count);
        } catch {
            setLiked(!next);
            setLikes(comment.likes_count);
            toast({ variant: 'destructive', title: 'Could not update like' });
        }
    }

    function submitReply(e: FormEvent) {
        e.preventDefault();
        replyForm.post(`/launches/${encodeURIComponent(launchSlug)}/comments`, {
            preserveScroll: true,
            onSuccess: () => {
                replyForm.reset('body');
                setReplying(false);
            },
        });
    }

    function submitReport() {
        router.post(
            `/launch-comments/${comment.id}/report`,
            { reason: reportReason, details: reportDetails },
            { preserveScroll: true, onSuccess: () => setReporting(false) },
        );
    }

    return (
        <div className={isReply ? 'ml-6 mt-3 border-l-2 border-border pl-4' : 'rounded-lg border border-border bg-surface p-4'}>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                {comment.author_username ? (
                    <Link href={`/u/${comment.author_username}`} className="font-semibold text-foreground hover:underline">
                        {comment.author}
                    </Link>
                ) : (
                    <span className="font-semibold text-foreground">{comment.author}</span>
                )}
                {comment.is_maker && <Badge variant="primary">Maker</Badge>}
                <span>· {formatDate(comment.created_at)}</span>
            </div>
            <p className="mt-2 whitespace-pre-line text-sm text-foreground">{comment.body}</p>
            <div className="mt-3 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                <button
                    type="button"
                    onClick={toggleLike}
                    aria-pressed={liked}
                    className={`inline-flex items-center gap-1 hover:text-foreground ${liked ? 'font-semibold text-primary' : ''}`}
                >
                    <Heart className="h-3.5 w-3.5" fill={liked ? 'currentColor' : 'none'} aria-hidden="true" />
                    <span>{likes}</span>
                </button>
                {!isReply && auth?.user && (
                    <button
                        type="button"
                        onClick={() => setReplying((r) => !r)}
                        className="inline-flex items-center gap-1 hover:text-foreground"
                    >
                        <Reply className="h-3.5 w-3.5" aria-hidden="true" />
                        Reply
                    </button>
                )}
                {comment.can_report && (
                    <button
                        type="button"
                        onClick={() => setReporting(true)}
                        className="inline-flex items-center gap-1 hover:text-foreground"
                    >
                        <Flag className="h-3.5 w-3.5" aria-hidden="true" />
                        Report
                    </button>
                )}
                {comment.can_delete && (
                    <button
                        type="button"
                        onClick={() => router.delete(`/launch-comments/${comment.id}`, { preserveScroll: true })}
                        className="inline-flex items-center gap-1 text-destructive hover:underline"
                    >
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                        Delete
                    </button>
                )}
            </div>

            {replying && (
                <form onSubmit={submitReply} className="mt-3 space-y-2" aria-label="Reply to comment">
                    <Label htmlFor={`reply-${comment.id}`} className="sr-only">
                        Write a reply
                    </Label>
                    <Textarea
                        id={`reply-${comment.id}`}
                        rows={2}
                        placeholder="Write a reply..."
                        value={replyForm.data.body}
                        onChange={(e) => replyForm.setData('body', e.target.value)}
                        required
                    />
                    <FieldError message={replyForm.errors.body} />
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" disabled={replyForm.processing}>
                            Post reply
                        </Button>
                        <Button type="button" size="sm" variant="secondary" onClick={() => setReplying(false)}>
                            Cancel
                        </Button>
                    </div>
                </form>
            )}

            {comment.replies && comment.replies.length > 0 && (
                <div>
                    {comment.replies.map((reply) => (
                        <CommentCard key={reply.id} comment={reply} launchSlug={launchSlug} isReply />
                    ))}
                </div>
            )}

            {reporting && (
                <Dialog open onOpenChange={(o) => !o && setReporting(false)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Report comment</DialogTitle>
                            <DialogDescription>Let moderators know why this comment should be reviewed.</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3">
                            <div>
                                <Label htmlFor={`reason-${comment.id}`}>Reason</Label>
                                <NativeSelect
                                    id={`reason-${comment.id}`}
                                    value={reportReason}
                                    onChange={(e) => setReportReason(e.target.value)}
                                >
                                    <option value="spam">Spam</option>
                                    <option value="abusive">Abusive or harassing</option>
                                    <option value="off_topic">Off-topic</option>
                                    <option value="other">Other</option>
                                </NativeSelect>
                            </div>
                            <div>
                                <Label htmlFor={`details-${comment.id}`}>Details (optional)</Label>
                                <Textarea
                                    id={`details-${comment.id}`}
                                    rows={3}
                                    value={reportDetails}
                                    onChange={(e) => setReportDetails(e.target.value)}
                                />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button variant="secondary" onClick={() => setReporting(false)}>
                                Cancel
                            </Button>
                            <Button onClick={submitReport}>Send report</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}

export default function Show({ launch, product, comments, timezone }: Props) {
    const { auth } = usePage<PageProps>().props;
    const commentForm = useForm({ body: '' });

    function submitComment(e: FormEvent) {
        e.preventDefault();
        commentForm.post(`/launches/${encodeURIComponent(launch.slug)}/comments`, {
            preserveScroll: true,
            onSuccess: () => commentForm.reset('body'),
        });
    }

    return (
        <PublicLayout>
            <Head title={`${product.name} Launch (${launch.launch_date})`} />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <AdminFlash />
                <div className="mb-4 text-sm text-muted-foreground">
                    <Link href="/launches" className="hover:underline">
                        Launches
                    </Link>{' '}
                    / <span>{launch.launch_date}</span>
                </div>

                <Card className="p-6">
                    <header className="flex flex-col gap-4 sm:flex-row sm:items-start">
                        {product.logo_url ? (
                            <img src={product.logo_url} alt="" className="h-16 w-16 shrink-0 rounded-lg object-cover" />
                        ) : (
                            <div
                                aria-hidden="true"
                                className="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-2xl font-semibold text-primary"
                            >
                                {product.name.charAt(0).toUpperCase()}
                            </div>
                        )}
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold tracking-tight">{product.name}</h1>
                                <Badge variant={launch.status === 'live' ? 'primary' : 'default'}>
                                    {STATUS_LABELS[launch.status] ?? launch.status}
                                </Badge>
                                {launch.ranking?.badge && (
                                    <Badge variant="primary">
                                        <Award className="mr-1 h-3 w-3" aria-hidden="true" />
                                        {launch.ranking.badge === 'product_of_the_day'
                                            ? '#1 Product of the Day'
                                            : `#${launch.ranking.rank} Top 5`}
                                    </Badge>
                                )}
                            </div>
                            <p className="mt-1 text-base text-muted-foreground">{launch.tagline}</p>
                            <div className="mt-3 flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <Calendar className="h-4 w-4" aria-hidden="true" />
                                    Launch day: {launch.launch_date} ({timezone})
                                </span>
                                {product.categories.map((c) => (
                                    <Link key={c.slug} href={`/categories/${c.slug}`}>
                                        <Badge variant="default">{c.name}</Badge>
                                    </Link>
                                ))}
                            </div>
                        </div>
                        <LaunchUpvoteButton
                            slug={launch.slug}
                            count={launch.ranking ? launch.ranking.votes : launch.votes_count}
                            voted={launch.viewer_voted}
                            disabled={launch.status !== 'live'}
                        />
                    </header>

                    {launch.description && (
                        <div className="mt-6 border-t border-border pt-5">
                            <h2 className="mb-2 text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                                About this launch
                            </h2>
                            <p className="whitespace-pre-line text-sm leading-relaxed text-foreground">
                                {launch.description}
                            </p>
                        </div>
                    )}

                    {launch.ranking?.badge_url && (
                        <div className="mt-6 flex flex-wrap items-center gap-4 border-t border-border pt-5">
                            <img loading="lazy"
                                src={launch.ranking.badge_url}
                                alt={`${product.name} launch award badge`}
                                width={260}
                                height={58}
                            />
                            <div className="text-xs text-muted-foreground">
                                <p className="font-medium text-foreground">Finalized launch award</p>
                                <a href={launch.ranking.badge_url} target="_blank" rel="noopener noreferrer" className="text-primary hover:underline">
                                    Open embeddable SVG badge
                                </a>
                            </div>
                        </div>
                    )}

                    <div className="mt-6 flex flex-wrap items-center gap-3 border-t border-border pt-5">
                        <Button asChild variant="secondary">
                            <Link href={`/products/${product.slug}`}>View full product listing</Link>
                        </Button>
                        {product.website_url && (
                            <Button asChild variant="secondary">
                                <a href={product.website_url} target="_blank" rel="noopener noreferrer">
                                    Visit website
                                    <ExternalLink className="ml-1.5 h-4 w-4" aria-hidden="true" />
                                </a>
                            </Button>
                        )}
                        {launch.can_edit && (
                            <Button asChild variant="ghost">
                                <Link href={`/owner/launches/${launch.id}/edit`}>Edit launch</Link>
                            </Button>
                        )}
                    </div>
                </Card>

                <section aria-labelledby="launch-discussion" className="mt-8">
                    <h2 id="launch-discussion" className="mb-4 flex items-center gap-2 text-lg font-semibold">
                        <MessageSquare className="h-5 w-5" aria-hidden="true" />
                        Launch discussion ({launch.comments_count})
                    </h2>

                    {auth?.user ? (
                        <form onSubmit={submitComment} className="mb-6 space-y-3" aria-label="Post a comment">
                            <Label htmlFor="comment-body">Add a comment</Label>
                            <Textarea
                                id="comment-body"
                                rows={3}
                                placeholder="Ask the maker a question or share your thoughts..."
                                value={commentForm.data.body}
                                onChange={(e) => commentForm.setData('body', e.target.value)}
                                required
                                aria-invalid={!!commentForm.errors.body}
                            />
                            <FieldError message={commentForm.errors.body} />
                            <Button type="submit" disabled={commentForm.processing}>
                                Post comment
                            </Button>
                        </form>
                    ) : (
                        <p className="mb-6 rounded-md border border-border bg-surface px-4 py-3 text-sm text-muted-foreground">
                            <Link href="/login" className="font-medium text-primary hover:underline">
                                Log in
                            </Link>{' '}
                            to join the launch discussion.
                        </p>
                    )}

                    {comments.length === 0 ? (
                        <p className="rounded-md border border-dashed border-border px-4 py-6 text-sm text-muted-foreground">
                            No comments yet. Be the first to ask the maker a question!
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {comments.map((c) => (
                                <CommentCard key={c.id} comment={c} launchSlug={launch.slug} />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </PublicLayout>
    );
}
