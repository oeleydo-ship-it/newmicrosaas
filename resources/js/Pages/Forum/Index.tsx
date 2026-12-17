import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { FOUNDER_BADGE_MAP, FOUNDER_BADGES } from '@/lib/founderBadges';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowBigDown,
    ArrowBigUp,
    Clock,
    ExternalLink,
    Flame,
    Lock,
    MessageSquare,
    Pin,
    Plus,
    Search,
    TrendingUp,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Topic {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    posts_count?: number;
}

interface ForumPostItem {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    link_url: string | null;
    status_badges?: string[];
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
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    topics: Topic[];
    active_topic: Topic | null;
    sort: 'hot' | 'new' | 'top';
    q: string;
    badge?: string;
    posts: Paginated<ForumPostItem>;
}

function VoteColumn({ slug, initialScore, initialVote }: { slug: string; initialScore: number; initialVote: number }) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [score, setScore] = useState(initialScore);
    const [vote, setVote] = useState(initialVote);
    const [busy, setBusy] = useState(false);

    const cast = async (next: 1 | -1) => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (busy) return;
        const target = vote === next ? 0 : next;
        setBusy(true);
        try {
            const res = await axios.post<{ vote: number; score: number }>(`/forum/${slug}/vote`, { value: target });
            setVote(res.data.vote);
            setScore(res.data.score);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex flex-col items-center gap-0.5 rounded-lg bg-muted/40 px-1.5 py-2">
            <button
                type="button"
                aria-label="Upvote"
                disabled={busy}
                onClick={() => cast(1)}
                className={`rounded p-1 transition-colors ${
                    vote === 1 ? 'text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                <ArrowBigUp className={`h-5 w-5 ${vote === 1 ? 'fill-current' : ''}`} />
            </button>
            <span className={`text-xs font-semibold tabular-nums ${vote === 1 ? 'text-primary' : vote === -1 ? 'text-destructive' : ''}`}>
                {score}
            </span>
            <button
                type="button"
                aria-label="Downvote"
                disabled={busy}
                onClick={() => cast(-1)}
                className={`rounded p-1 transition-colors ${
                    vote === -1 ? 'text-destructive' : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                <ArrowBigDown className={`h-5 w-5 ${vote === -1 ? 'fill-current' : ''}`} />
            </button>
        </div>
    );
}

export default function ForumIndex({ topics, active_topic, sort, q, badge = '', posts }: Props) {
    const [search, setSearch] = useState(q);

    const baseUrl = active_topic ? `/forum/t/${active_topic.slug}` : '/forum';

    const onSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get(baseUrl, { sort, q: search || undefined, badge: badge || undefined }, { preserveState: true });
    };

    const toggleBadge = (key: string) => {
        router.get(baseUrl, { sort, q: q || undefined, badge: badge === key ? undefined : key }, { preserveState: true });
    };

    const sortOptions: { key: 'hot' | 'new' | 'top'; label: string; icon: JSX.Element }[] = [
        { key: 'hot', label: 'Hot', icon: <Flame className="h-4 w-4" aria-hidden="true" /> },
        { key: 'new', label: 'New', icon: <Clock className="h-4 w-4" aria-hidden="true" /> },
        { key: 'top', label: 'Top', icon: <TrendingUp className="h-4 w-4" aria-hidden="true" /> },
    ];

    return (
        <PublicLayout>
            <Head title={active_topic ? `${active_topic.name} — Community Forum` : 'Community Forum'} />

            <div className="mx-auto w-full max-w-[1440px] px-4 py-8 sm:px-6 lg:px-8 xl:px-10">
                <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            {active_topic ? `t/${active_topic.slug} — ${active_topic.name}` : 'Community Forum'}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {active_topic?.description ?? 'Discuss AI tools, workflows, launches, and feedback with the community.'}
                        </p>
                    </div>
                    <Link
                        href={active_topic ? `/forum/create?topic=${active_topic.slug}` : '/forum/create'}
                        className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm hover:bg-primary/90"
                    >
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        New Post
                    </Link>
                </div>

                <div className="grid gap-6 lg:grid-cols-4">
                    {/* Sidebar Topics */}
                    <aside className="space-y-4 lg:col-span-1">
                        <Card className="p-4">
                            <h2 className="mb-3 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                Topics
                            </h2>
                            <nav className="space-y-1">
                                <Link
                                    href="/forum"
                                    className={`flex items-center justify-between rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                        !active_topic
                                            ? 'bg-primary/10 text-primary'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                    }`}
                                >
                                    <span>All Discussions</span>
                                </Link>
                                {topics.map((t) => (
                                    <Link
                                        key={t.id}
                                        href={`/forum/t/${t.slug}`}
                                        className={`flex items-center justify-between rounded-md px-3 py-2 text-sm font-medium transition-colors ${
                                            active_topic?.slug === t.slug
                                                ? 'bg-primary/10 text-primary'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        <span>t/{t.slug}</span>
                                        <span className="text-xs opacity-70">{t.posts_count ?? 0}</span>
                                    </Link>
                                ))}
                            </nav>
                        </Card>
                    </aside>

                    {/* Feed */}
                    <div className="space-y-4 lg:col-span-3">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-surface p-3">
                            <div className="flex items-center gap-1">
                                {sortOptions.map((opt) => (
                                    <Link
                                        key={opt.key}
                                        href={baseUrl}
                                        data={{ sort: opt.key, q: q || undefined }}
                                        className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                            sort === opt.key
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                        }`}
                                    >
                                        {opt.icon}
                                        {opt.label}
                                    </Link>
                                ))}
                            </div>

                            <form onSubmit={onSearch} className="flex items-center gap-2">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Search discussions..."
                                        className="pl-8 text-sm"
                                    />
                                </div>
                                <Button type="submit" variant="secondary" size="sm">
                                    Search
                                </Button>
                            </form>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {FOUNDER_BADGES.map((b) => {
                                const active = badge === b.key;
                                return (
                                    <button
                                        key={b.key}
                                        type="button"
                                        onClick={() => toggleBadge(b.key)}
                                        className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                            active ? 'border-primary bg-primary text-primary-foreground' : `${b.className} hover:opacity-80`
                                        }`}
                                    >
                                        {b.label}
                                    </button>
                                );
                            })}
                        </div>

                        {posts.data.length === 0 ? (
                            <Card className="p-10 text-center">
                                <p className="text-base font-medium">No discussions yet.</p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Be the first to start a conversation in {active_topic ? `t/${active_topic.slug}` : 'the forum'}.
                                </p>
                                <div className="mt-4">
                                    <Link
                                        href="/forum/create"
                                        className="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                                    >
                                        <Plus className="h-4 w-4" aria-hidden="true" />
                                        Create Post
                                    </Link>
                                </div>
                            </Card>
                        ) : (
                            <div className="space-y-3">
                                {posts.data.map((post) => (
                                    <Card key={post.id} className="flex gap-3 p-4 transition-colors hover:border-primary/40">
                                        <VoteColumn slug={post.slug} initialScore={post.score} initialVote={post.viewer_vote} />

                                        <div className="min-w-0 flex-1">
                                            <div className="mb-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                {post.topic && (
                                                    <Link
                                                        href={`/forum/t/${post.topic.slug}`}
                                                        className="font-semibold text-foreground hover:underline"
                                                    >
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
                                                        <time dateTime={post.created_at}>
                                                            {new Date(post.created_at).toLocaleDateString()}
                                                        </time>
                                                    </>
                                                )}
                                                {post.is_pinned && (
                                                    <Badge variant="default" className="inline-flex items-center gap-1">
                                                        <Pin className="h-3 w-3" /> Pinned
                                                    </Badge>
                                                )}
                                                {post.is_locked && (
                                                    <Badge variant="default" className="inline-flex items-center gap-1">
                                                        <Lock className="h-3 w-3" /> Locked
                                                    </Badge>
                                                )}
                                                {(post.status_badges ?? []).map((bk) => {
                                                    const def = FOUNDER_BADGE_MAP[bk];
                                                    if (!def) return null;
                                                    return (
                                                        <span
                                                            key={bk}
                                                            className={`inline-flex rounded-full border px-2 py-0.5 text-[11px] font-medium ${def.className}`}
                                                        >
                                                            {def.label}
                                                        </span>
                                                    );
                                                })}
                                            </div>

                                            <Link href={`/forum/${post.slug}`} className="block">
                                                <h2 className="text-base font-semibold leading-snug text-foreground hover:text-primary">
                                                    {post.title}
                                                </h2>
                                            </Link>

                                            <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">{post.excerpt}</p>

                                            <div className="mt-3 flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                                                <Link
                                                    href={`/forum/${post.slug}`}
                                                    className="inline-flex items-center gap-1.5 font-medium hover:text-foreground"
                                                >
                                                    <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                                    {post.comments_count} {post.comments_count === 1 ? 'comment' : 'comments'}
                                                </Link>

                                                {post.product && (
                                                    <Link
                                                        href={`/products/${post.product.slug}`}
                                                        className="rounded-full bg-primary/10 px-2.5 py-0.5 font-medium text-primary hover:bg-primary/20"
                                                    >
                                                        Product: {post.product.name}
                                                    </Link>
                                                )}

                                                {post.link_url && (
                                                    <a
                                                        href={post.link_url}
                                                        target="_blank"
                                                        rel="noopener noreferrer nofollow"
                                                        className="inline-flex items-center gap-1 hover:text-foreground"
                                                    >
                                                        <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                                        External link
                                                    </a>
                                                )}
                                            </div>
                                        </div>
                                    </Card>
                                ))}
                            </div>
                        )}

                        {posts.last_page > 1 && (
                            <div className="flex flex-wrap items-center justify-center gap-1 pt-2">
                                {posts.links.map((link, idx) =>
                                    link.url ? (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            className={`rounded-md px-3 py-1.5 text-sm ${
                                                link.active
                                                    ? 'bg-primary text-primary-foreground'
                                                    : 'border border-border hover:bg-muted'
                                            }`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ) : (
                                        <span
                                            key={idx}
                                            className="rounded-md px-3 py-1.5 text-sm text-muted-foreground opacity-50"
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ),
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
