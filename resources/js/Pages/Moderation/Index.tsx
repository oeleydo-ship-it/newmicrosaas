import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';
import { Check, EyeOff, Inbox, Lock, MessageSquare, MessageSquareWarning, Pin, Rocket, Trash2, Unlock } from 'lucide-react';

interface SubmissionItem {
    id: number;
    domain: string;
    submitted_url: string;
    submitter: string;
    created_at: string | null;
    review_url: string;
}

interface ReportItem {
    id: number;
    review_id: number;
    reason: string;
    product_name: string;
    review_body: string;
    review_hidden: boolean;
    reporter: string;
    created_at: string | null;
}

interface LaunchItem {
    id: number;
    title: string;
    product_name: string;
    submitter: string;
    launch_date: string | null;
}

interface ForumPostItem {
    id: number;
    title: string;
    slug: string;
    topic: string;
    author: string;
    score: number;
    comments_count: number;
    is_pinned: boolean;
    is_locked: boolean;
    created_at: string | null;
}

interface Props {
    counts?: {
        pending_submissions: number;
        open_reports: number;
        pending_launches: number;
        forum_posts: number;
    };
    pending_submissions?: SubmissionItem[];
    open_reports?: ReportItem[];
    pending_launches?: LaunchItem[];
    recent_forum_posts?: ForumPostItem[];
}

export default function ModerationIndex({
    counts = { pending_submissions: 0, open_reports: 0, pending_launches: 0, forum_posts: 0 },
    pending_submissions = [],
    open_reports = [],
    pending_launches = [],
    recent_forum_posts = [],
}: Props) {
    return (
        <AdminLayout>
            <Head title="Moderation Queue" />

            <div className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight">Moderation Queue</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Review pending website submissions, flagged reviews, launch requests, and community forum posts.
                </p>
            </div>

            {/* Summary KPI Cards */}
            <div className="mb-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Link href="/admin/submissions">
                    <Card className="p-4 transition-colors hover:border-primary/50">
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>Pending submissions</span>
                            <Inbox className="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold">{counts.pending_submissions}</p>
                    </Card>
                </Link>
                <Link href="/admin/reviews">
                    <Card className="p-4 transition-colors hover:border-primary/50">
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>Open review reports</span>
                            <MessageSquareWarning className="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold">{counts.open_reports}</p>
                    </Card>
                </Link>
                <Link href="/admin/launches">
                    <Card className="p-4 transition-colors hover:border-primary/50">
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>Pending launches</span>
                            <Rocket className="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold">{counts.pending_launches}</p>
                    </Card>
                </Link>
                <Link href="/forum">
                    <Card className="p-4 transition-colors hover:border-primary/50">
                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                            <span>Forum discussions</span>
                            <MessageSquare className="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p className="mt-2 text-2xl font-bold">{counts.forum_posts}</p>
                    </Card>
                </Link>
            </div>

            <div className="space-y-8">
                {/* Pending Submissions */}
                <section>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-base font-semibold">Pending Submissions</h2>
                        <Link href="/admin/submissions" className="text-xs font-medium text-primary hover:underline">
                            View all submissions &rarr;
                        </Link>
                    </div>
                    <Card className="overflow-x-auto">
                        {pending_submissions.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">All caught up! No submissions waiting for review.</p>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border text-muted-foreground">
                                    <tr>
                                        <th className="p-3 font-medium">Website</th>
                                        <th className="p-3 font-medium">Submitter</th>
                                        <th className="p-3 font-medium">Submitted</th>
                                        <th className="p-3 text-right font-medium">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {pending_submissions.map((s) => (
                                        <tr key={s.id}>
                                            <td className="p-3">
                                                <div className="font-medium">{s.domain}</div>
                                                <div className="max-w-xs truncate text-xs text-muted-foreground">{s.submitted_url}</div>
                                            </td>
                                            <td className="p-3 text-muted-foreground">{s.submitter}</td>
                                            <td className="p-3 text-xs text-muted-foreground">{formatDate(s.created_at)}</td>
                                            <td className="p-3 text-right">
                                                <Button asChild size="sm">
                                                    <Link href={s.review_url}>Review</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </Card>
                </section>

                {/* Open Review Reports */}
                <section>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-base font-semibold">Reported Reviews</h2>
                        <Link href="/admin/reviews" className="text-xs font-medium text-primary hover:underline">
                            Open review moderation &rarr;
                        </Link>
                    </div>
                    <Card className="divide-y divide-border">
                        {open_reports.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">No open review reports.</p>
                        ) : (
                            open_reports.map((r) => (
                                <div key={r.id} className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <span className="font-semibold text-foreground">{r.product_name}</span>
                                            <Badge variant="warning">{r.reason}</Badge>
                                            <span>Reported by {r.reporter}</span>
                                        </div>
                                        <p className="mt-1 text-sm text-foreground/90">{r.review_body}</p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        onClick={() =>
                                            router.post(
                                                `/admin/reviews/${r.review_id}/${r.review_hidden ? 'unhide' : 'hide'}`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <EyeOff className="h-3.5 w-3.5" aria-hidden="true" />
                                        {r.review_hidden ? 'Unhide' : 'Hide review'}
                                    </Button>
                                </div>
                            ))
                        )}
                    </Card>
                </section>

                {/* Pending Launches */}
                <section>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-base font-semibold">Pending Launches</h2>
                        <Link href="/admin/launches" className="text-xs font-medium text-primary hover:underline">
                            Open launch queue &rarr;
                        </Link>
                    </div>
                    <Card className="divide-y divide-border">
                        {pending_launches.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">No pending launches to review.</p>
                        ) : (
                            pending_launches.map((l) => (
                                <div key={l.id} className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div>
                                        <p className="text-sm font-semibold">{l.product_name}</p>
                                        <p className="text-xs text-muted-foreground">
                                            By {l.submitter} {l.launch_date ? `· Target date: ${l.launch_date}` : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => router.post(`/admin/launches/${l.id}/approve`, {}, { preserveScroll: true })}
                                        >
                                            <Check className="h-3.5 w-3.5" aria-hidden="true" /> Approve
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/admin/launches/${l.id}/reject`, {}, { preserveScroll: true })}
                                        >
                                            Reject
                                        </Button>
                                    </div>
                                </div>
                            ))
                        )}
                    </Card>
                </section>

                {/* Recent Forum Posts */}
                <section>
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-base font-semibold">Recent Community Forum Posts</h2>
                        <Link href="/forum" className="text-xs font-medium text-primary hover:underline">
                            Open forum &rarr;
                        </Link>
                    </div>
                    <Card className="divide-y divide-border">
                        {recent_forum_posts.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">No forum posts yet.</p>
                        ) : (
                            recent_forum_posts.map((p) => (
                                <div key={p.id} className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div className="min-w-0 flex-1">
                                        <Link href={`/forum/${p.slug}`} className="font-medium hover:text-primary">
                                            {p.title}
                                        </Link>
                                        <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            <span>t/{p.topic}</span>
                                            <span>·</span>
                                            <span>By {p.author}</span>
                                            <span>·</span>
                                            <span>{p.score} pts · {p.comments_count} comments</span>
                                            {p.is_pinned && <Badge variant="default">Pinned</Badge>}
                                            {p.is_locked && <Badge variant="warning">Locked</Badge>}
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/forum/${p.slug}/pin`, {}, { preserveScroll: true })}
                                        >
                                            <Pin className="h-3.5 w-3.5" aria-hidden="true" />
                                            {p.is_pinned ? 'Unpin' : 'Pin'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => router.post(`/forum/${p.slug}/lock`, {}, { preserveScroll: true })}
                                        >
                                            {p.is_locked ? <Unlock className="h-3.5 w-3.5" /> : <Lock className="h-3.5 w-3.5" />}
                                            {p.is_locked ? 'Unlock' : 'Lock'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive"
                                            onClick={() => {
                                                if (window.confirm(`Delete forum post "${p.title}"?`)) {
                                                    router.delete(`/forum/${p.slug}`, { preserveScroll: true });
                                                }
                                            }}
                                        >
                                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Button>
                                    </div>
                                </div>
                            ))
                        )}
                    </Card>
                </section>
            </div>
        </AdminLayout>
    );
}
