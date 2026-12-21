import { formatDateTime } from '@/lib/format';
import Breadcrumbs, { Crumb } from '@/Components/seo/Breadcrumbs';
import PublicLayout from '@/Layouts/PublicLayout';
import { FOUNDER_BADGE_MAP, FOUNDER_BADGES } from '@/lib/founderBadges';
import { Head, Link, router } from '@inertiajs/react';
import { Clock, ExternalLink, Flame, Lock, MessageCircle, Pin, Plus, Search, TrendingUp, X } from 'lucide-react';
import { FormEvent, useState } from 'react';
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
    SharePill,
    TopicAvatar,
    timeAgo,
    VotePill,
} from './partials/ForumChrome';

interface ForumPostItem {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    link_url: string | null;
    image_url?: string | null;
    video?: ForumVideo | null;
    status_badges?: string[];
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
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    topics: ForumTopicItem[];
    active_topic: ForumTopicItem | null;
    sort: 'hot' | 'new' | 'top';
    q: string;
    badge?: string;
    posts: Paginated<ForumPostItem>;
    seo?: { title?: string; breadcrumbs?: Crumb[] };
}

function PostCard({ post }: { post: ForumPostItem }) {
    const open = () => router.visit(`/forum/${post.slug}`);
    const hasMedia = Boolean(post.video || post.image_url);

    return (
        <article
            onClick={(e) => {
                // Whole card opens the post, unless the click was on an inner link or button.
                if ((e.target as HTMLElement).closest('a,button')) return;
                open();
            }}
            className="group cursor-pointer rounded-2xl px-4 py-3 transition-colors hover:bg-muted/50"
        >
            <div className="mb-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-muted-foreground">
                {post.topic ? (
                    <Link
                        href={`/forum/t/${post.topic.slug}`}
                        className="inline-flex items-center gap-1.5 font-semibold text-foreground hover:underline"
                    >
                        <TopicAvatar slug={post.topic.slug} />
                        t/{post.topic.slug}
                    </Link>
                ) : (
                    <span className="font-semibold text-foreground">t/general</span>
                )}
                {post.created_at && (
                    <>
                        <span aria-hidden="true">•</span>
                        <time suppressHydrationWarning dateTime={post.created_at} title={formatDateTime(post.created_at)}>
                            {timeAgo(post.created_at)}
                        </time>
                    </>
                )}
                <span aria-hidden="true">•</span>
                {post.author_username ? (
                    <Link href={`/u/${post.author_username}`} className="hover:underline">
                        u/{post.author_username}
                    </Link>
                ) : (
                    <span>{post.author}</span>
                )}
                {post.is_automated && <span title="Written with the help of AI and posted automatically">AI-assisted</span>}
                {post.is_pinned && (
                    <span className="inline-flex items-center gap-1 font-semibold text-emerald-600">
                        <Pin className="h-3 w-3" aria-hidden="true" /> Pinned
                    </span>
                )}
                {post.is_locked && (
                    <span className="inline-flex items-center gap-1 font-semibold text-amber-600">
                        <Lock className="h-3 w-3" aria-hidden="true" /> Locked
                    </span>
                )}
            </div>

            <h2 className="text-lg font-semibold leading-snug text-foreground">
                <Link href={`/forum/${post.slug}`}>{post.title}</Link>
            </h2>

            {((post.status_badges ?? []).length > 0 || post.product) && (
                <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                    {(post.status_badges ?? []).map((bk) => {
                        const def = FOUNDER_BADGE_MAP[bk];
                        if (!def) return null;
                        return (
                            <span
                                key={bk}
                                className={`inline-flex rounded-full border px-2 py-0.5 text-[11px] font-semibold ${def.className}`}
                            >
                                {def.label}
                            </span>
                        );
                    })}
                    {post.product && (
                        <Link
                            href={`/products/${post.product.slug}`}
                            className="inline-flex rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary hover:bg-primary/20"
                        >
                            {post.product.name}
                        </Link>
                    )}
                </div>
            )}

            {post.excerpt && (
                <p className={`mt-1.5 text-sm leading-relaxed text-foreground/75 ${hasMedia ? 'line-clamp-2' : 'line-clamp-3'}`}>
                    {post.excerpt}
                </p>
            )}

            {post.video ? (
                <div className="mt-3">
                    <PostVideo video={post.video} title={post.title} />
                </div>
            ) : post.image_url ? (
                <div className="mt-3">
                    <PostImage src={post.image_url} alt={post.title} href={`/forum/${post.slug}`} />
                </div>
            ) : null}

            {post.link_url && (
                <a
                    href={post.link_url}
                    target="_blank"
                    rel="ugc nofollow noopener noreferrer"
                    className="mt-2 inline-flex max-w-full items-center gap-1.5 truncate text-xs font-medium text-sky-600 hover:underline dark:text-sky-400"
                >
                    <ExternalLink className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span className="truncate">{post.link_url.replace(/^https?:\/\//, '')}</span>
                </a>
            )}

            <div className="mt-3 flex flex-wrap items-center gap-2">
                <VotePill url={`/forum/${post.slug}/vote`} initialScore={post.score} initialVote={post.viewer_vote} />
                <Link href={`/forum/${post.slug}#comments`} className={pillClass}>
                    <MessageCircle className="h-4 w-4" aria-hidden="true" />
                    {formatCount(post.comments_count)}
                </Link>
                <SharePill path={`/forum/${post.slug}`} />
            </div>
        </article>
    );
}

export default function ForumIndex({ topics, active_topic, sort, q, badge = '', posts, seo }: Props) {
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
            {/* Same title the server prints (ForumSeo::forFeed), so crawlers and visitors see one title. */}
            <Head title={seo?.title ?? (active_topic ? `${active_topic.name} discussions` : 'Community Forum')} />

            <ForumShell
                left={<ForumLeftRail topics={topics} activeSlug={active_topic?.slug} sort={sort} />}
                right={<ForumRightRail topics={topics} activeTopic={active_topic} />}
            >
                <Breadcrumbs items={seo?.breadcrumbs} className="mb-3 px-1" />

                {/* Community banner (topic) or page heading (all) */}
                {active_topic ? (
                    <div className="mb-4 overflow-hidden rounded-2xl border border-border">
                        <div className="h-20 bg-gradient-to-r from-primary via-orange-400 to-amber-300 sm:h-24" />
                        <div className="flex flex-wrap items-end justify-between gap-3 px-4 pb-4">
                            <div className="-mt-6 flex items-end gap-3">
                                <span className="rounded-full ring-4 ring-background">
                                    <TopicAvatar slug={active_topic.slug} size="lg" />
                                </span>
                                <div className="pb-0.5">
                                    <h1 className="text-xl font-bold tracking-tight sm:text-2xl">{active_topic.name}</h1>
                                    <p className="text-xs text-muted-foreground">t/{active_topic.slug}</p>
                                </div>
                            </div>
                            <Link
                                href={`/forum/create?topic=${active_topic.slug}`}
                                className="inline-flex h-9 items-center gap-1.5 rounded-full border border-border px-4 text-sm font-semibold hover:bg-muted"
                            >
                                <Plus className="h-4 w-4" aria-hidden="true" />
                                Create Post
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-3 px-1">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight">Community Forum</h1>
                            <p className="text-sm text-muted-foreground">
                                Discuss AI tools, workflows, launches, and feedback with the community.
                            </p>
                        </div>
                        <Link
                            href="/forum/create"
                            className="inline-flex h-9 items-center gap-1.5 rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                        >
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            Create Post
                        </Link>
                    </div>
                )}

                {/* Sort tabs + search */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border">
                    <div className="flex items-center" role="tablist" aria-label="Sort discussions">
                        {sortOptions.map((opt) => (
                            <Link
                                key={opt.key}
                                href={baseUrl}
                                data={{ sort: opt.key, q: q || undefined, badge: badge || undefined }}
                                role="tab"
                                aria-selected={sort === opt.key}
                                className={`-mb-px inline-flex items-center gap-1.5 border-b-2 px-4 py-2.5 text-sm font-semibold transition-colors ${
                                    sort === opt.key
                                        ? 'border-foreground text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {opt.icon}
                                {opt.label}
                            </Link>
                        ))}
                    </div>

                    <form onSubmit={onSearch} className="mb-2 w-full sm:w-auto">
                        <label className="relative block">
                            <span className="sr-only">Search discussions</span>
                            <Search
                                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder={active_topic ? `Search in t/${active_topic.slug}` : 'Search discussions'}
                                className="h-9 w-full rounded-full border-0 bg-muted pl-9 pr-4 text-sm placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 sm:w-64"
                            />
                        </label>
                    </form>
                </div>

                {/* Flair filters */}
                <div className="flex flex-wrap items-center gap-2 px-1 py-3">
                    {FOUNDER_BADGES.map((b) => {
                        const active = badge === b.key;
                        return (
                            <button
                                key={b.key}
                                type="button"
                                aria-pressed={active}
                                onClick={() => toggleBadge(b.key)}
                                className={`inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${
                                    active ? 'border-foreground bg-foreground text-background' : `${b.className} hover:opacity-80`
                                }`}
                            >
                                {b.label}
                                {active && <X className="h-3 w-3" aria-hidden="true" />}
                            </button>
                        );
                    })}
                </div>

                {posts.data.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-border p-10 text-center">
                        <p className="text-base font-semibold">No discussions yet.</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Be the first to start a conversation in {active_topic ? `t/${active_topic.slug}` : 'the forum'}.
                        </p>
                        <Link
                            href={active_topic ? `/forum/create?topic=${active_topic.slug}` : '/forum/create'}
                            className="mt-4 inline-flex h-9 items-center gap-1.5 rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                        >
                            <Plus className="h-4 w-4" aria-hidden="true" />
                            Create Post
                        </Link>
                    </div>
                ) : (
                    <div className="divide-y divide-border">
                        {posts.data.map((post) => (
                            <div key={post.id} className="py-1">
                                <PostCard post={post} />
                            </div>
                        ))}
                    </div>
                )}

                {posts.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-center gap-1 pt-6">
                        {posts.links.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={idx}
                                    href={link.url}
                                    className={`rounded-full px-3 py-1.5 text-sm font-medium ${
                                        link.active ? 'bg-foreground text-background' : 'bg-muted hover:bg-foreground/10'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={idx}
                                    className="rounded-full px-3 py-1.5 text-sm text-muted-foreground opacity-50"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                        )}
                    </div>
                )}
            </ForumShell>
        </PublicLayout>
    );
}
