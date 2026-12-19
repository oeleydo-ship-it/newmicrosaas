import { RICH_TEXT_CLASSES } from '@/Components/content/RichTextEditor';
import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowBigDown,
    ArrowBigUp,
    Check,
    ChevronDown,
    Clock,
    Flame,
    Home,
    Play,
    Plus,
    Share2,
    TrendingUp,
} from 'lucide-react';
import { ReactNode, useState } from 'react';

export interface ForumTopicItem {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    posts_count?: number;
}

/** A video the server recognised; embed_url is always built server-side from a validated id. */
export interface ForumVideo {
    provider: 'youtube' | 'vimeo' | 'loom';
    id: string;
    embed_url: string;
    thumbnail_url: string | null;
    watch_url: string;
}

const PROVIDER_LABEL: Record<ForumVideo['provider'], string> = {
    youtube: 'YouTube',
    vimeo: 'Vimeo',
    loom: 'Loom',
};

/* ------------------------------------------------------------------ */
/* Media and rich text                                                 */
/* ------------------------------------------------------------------ */

/** Server-sanitized rich text (posts and comments). */
export function RichContent({ html, className = '' }: { html: string; className?: string }) {
    return <div className={`${RICH_TEXT_CLASSES} ${className}`} dangerouslySetInnerHTML={{ __html: html }} />;
}

export function PostImage({ src, alt, href }: { src: string; alt: string; href?: string }) {
    const img = (
        <img
            src={src}
            alt={alt}
            loading="lazy"
            className="mx-auto max-h-[540px] w-full object-contain"
        />
    );
    return (
        <div className="overflow-hidden rounded-2xl border border-border bg-muted/40">
            {href ? (
                <Link href={href} aria-label={`Open post: ${alt}`} className="block">
                    {img}
                </Link>
            ) : (
                img
            )}
        </div>
    );
}

/**
 * Video player. In the feed it starts as a thumbnail and only loads the provider's iframe
 * when clicked, so a page of posts doesn't load a dozen players.
 */
export function PostVideo({ video, title, clickToPlay = true }: { video: ForumVideo; title: string; clickToPlay?: boolean }) {
    const [playing, setPlaying] = useState(!clickToPlay);
    const label = PROVIDER_LABEL[video.provider];

    return (
        <div className="relative aspect-video w-full overflow-hidden rounded-2xl border border-border bg-black">
            {playing ? (
                <iframe
                    src={clickToPlay ? `${video.embed_url}${video.embed_url.includes('?') ? '&' : '?'}autoplay=1` : video.embed_url}
                    title={`${label} video: ${title}`}
                    loading="lazy"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                    allowFullScreen
                    referrerPolicy="strict-origin-when-cross-origin"
                    className="absolute inset-0 h-full w-full"
                />
            ) : (
                <button
                    type="button"
                    onClick={() => setPlaying(true)}
                    aria-label={`Play ${label} video: ${title}`}
                    className="group absolute inset-0 flex h-full w-full items-center justify-center"
                >
                    {video.thumbnail_url ? (
                        <img src={video.thumbnail_url} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover opacity-90" />
                    ) : (
                        <span className="absolute inset-0 bg-gradient-to-br from-zinc-800 to-zinc-950" aria-hidden="true" />
                    )}
                    <span className="relative inline-flex h-16 w-16 items-center justify-center rounded-full bg-black/70 text-white shadow-lg transition-transform group-hover:scale-110 group-hover:bg-primary">
                        <Play className="ml-1 h-7 w-7 fill-current" aria-hidden="true" />
                    </span>
                    <span className="absolute bottom-3 left-3 rounded-full bg-black/70 px-2.5 py-1 text-xs font-semibold text-white">
                        {label}
                    </span>
                </button>
            )}
        </div>
    );
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

export function timeAgo(iso: string | null): string {
    if (!iso) return '';
    const seconds = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 1000));
    if (seconds < 60) return 'just now';
    const units: [number, string][] = [
        [60 * 60 * 24 * 365, 'yr.'],
        [60 * 60 * 24 * 30, 'mo.'],
        [60 * 60 * 24 * 7, 'wk.'],
        [60 * 60 * 24, 'd'],
        [60 * 60, 'hr.'],
        [60, 'min.'],
    ];
    for (const [size, label] of units) {
        if (seconds >= size) return `${Math.floor(seconds / size)} ${label} ago`;
    }
    return 'just now';
}

const AVATAR_COLORS = [
    'bg-orange-500',
    'bg-sky-500',
    'bg-emerald-500',
    'bg-violet-500',
    'bg-rose-500',
    'bg-amber-500',
    'bg-teal-500',
    'bg-indigo-500',
];

function colorFor(seed: string): string {
    let hash = 0;
    for (let i = 0; i < seed.length; i++) hash = (hash * 31 + seed.charCodeAt(i)) | 0;
    return AVATAR_COLORS[Math.abs(hash) % AVATAR_COLORS.length];
}

export function TopicAvatar({ slug, size = 'sm' }: { slug: string; size?: 'xs' | 'sm' | 'md' | 'lg' }) {
    const dims = {
        xs: 'h-5 w-5 text-[10px]',
        sm: 'h-6 w-6 text-[11px]',
        md: 'h-8 w-8 text-xs',
        lg: 'h-12 w-12 text-lg',
    }[size];
    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center rounded-full font-bold uppercase text-white ${dims} ${colorFor(slug)}`}
        >
            t/
        </span>
    );
}

export function UserAvatar({ name, size = 'sm' }: { name: string; size?: 'sm' | 'md' }) {
    const dims = size === 'md' ? 'h-8 w-8 text-xs' : 'h-7 w-7 text-[11px]';
    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center rounded-full font-semibold uppercase text-white ${dims} ${colorFor(name)}`}
        >
            {name.replace(/^u\//, '').charAt(0) || '?'}
        </span>
    );
}

/* ------------------------------------------------------------------ */
/* Voting                                                              */
/* ------------------------------------------------------------------ */

export function useVote(url: string, initialScore: number, initialVote: number) {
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
            const res = await axios.post<{ vote: number; score: number }>(url, { value: target });
            setVote(res.data.vote);
            setScore(res.data.score);
        } finally {
            setBusy(false);
        }
    };

    return { score, vote, busy, cast };
}

export function VotePill({
    url,
    initialScore,
    initialVote,
    variant = 'pill',
    label = 'post',
}: {
    url: string;
    initialScore: number;
    initialVote: number;
    variant?: 'pill' | 'plain';
    label?: string;
}) {
    const { score, vote, busy, cast } = useVote(url, initialScore, initialVote);

    const wrap =
        variant === 'pill'
            ? vote === 1
                ? 'bg-primary text-primary-foreground'
                : vote === -1
                  ? 'bg-indigo-600 text-white'
                  : 'bg-muted text-foreground'
            : 'text-muted-foreground';
    const active = vote !== 0 && variant === 'pill';
    const btn = active
        ? 'hover:bg-black/15'
        : 'hover:bg-foreground/10';

    return (
        <div className={`inline-flex h-8 items-center rounded-full ${wrap}`}>
            <button
                type="button"
                aria-label={`Upvote ${label}`}
                aria-pressed={vote === 1}
                disabled={busy}
                onClick={() => cast(1)}
                className={`inline-flex h-8 w-8 items-center justify-center rounded-full transition-colors ${btn} ${
                    !active && vote === 1 ? 'text-primary' : !active ? 'hover:text-primary' : ''
                }`}
            >
                <ArrowBigUp className={`h-5 w-5 ${vote === 1 ? 'fill-current' : ''}`} />
            </button>
            <span className="min-w-[1.25rem] text-center text-xs font-semibold tabular-nums">{formatCount(score)}</span>
            <button
                type="button"
                aria-label={`Downvote ${label}`}
                aria-pressed={vote === -1}
                disabled={busy}
                onClick={() => cast(-1)}
                className={`inline-flex h-8 w-8 items-center justify-center rounded-full transition-colors ${btn} ${
                    !active && vote === -1 ? 'text-indigo-600' : !active ? 'hover:text-indigo-600' : ''
                }`}
            >
                <ArrowBigDown className={`h-5 w-5 ${vote === -1 ? 'fill-current' : ''}`} />
            </button>
        </div>
    );
}

export function formatCount(n: number): string {
    const abs = Math.abs(n);
    if (abs >= 1_000_000) return `${(n / 1_000_000).toFixed(1).replace(/\.0$/, '')}M`;
    if (abs >= 1_000) return `${(n / 1_000).toFixed(1).replace(/\.0$/, '')}K`;
    return String(n);
}

export const pillClass =
    'inline-flex h-8 items-center gap-1.5 rounded-full bg-muted px-3 text-xs font-semibold text-foreground transition-colors hover:bg-foreground/10';

export function SharePill({ path }: { path: string }) {
    const [copied, setCopied] = useState(false);
    const share = async () => {
        const url = `${window.location.origin}${path}`;
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            window.prompt('Copy this link', url);
        }
    };
    return (
        <button type="button" onClick={share} className={pillClass}>
            {copied ? <Check className="h-4 w-4" aria-hidden="true" /> : <Share2 className="h-4 w-4" aria-hidden="true" />}
            {copied ? 'Copied' : 'Share'}
        </button>
    );
}

/* ------------------------------------------------------------------ */
/* Layout: left rail / feed / right rail                               */
/* ------------------------------------------------------------------ */

function RailLink({ href, active, icon, children }: { href: string; active: boolean; icon: ReactNode; children: ReactNode }) {
    return (
        <Link
            href={href}
            className={`flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors ${
                active ? 'bg-muted font-semibold text-foreground' : 'text-foreground/80 hover:bg-muted/60'
            }`}
        >
            {icon}
            <span className="truncate">{children}</span>
        </Link>
    );
}

export function ForumLeftRail({
    topics,
    activeSlug,
    sort,
}: {
    topics: ForumTopicItem[];
    activeSlug?: string | null;
    sort?: string | null;
}) {
    const [open, setOpen] = useState(true);
    const onFeed = !activeSlug && sort !== undefined && sort !== null;

    return (
        <nav aria-label="Forum navigation" className="space-y-1 py-4 pr-4">
            <RailLink href="/forum" active={onFeed && sort === 'hot'} icon={<Home className="h-5 w-5" aria-hidden="true" />}>
                Home
            </RailLink>
            <RailLink
                href="/forum?sort=top"
                active={onFeed && sort === 'top'}
                icon={<TrendingUp className="h-5 w-5" aria-hidden="true" />}
            >
                Popular
            </RailLink>
            <RailLink
                href="/forum?sort=new"
                active={onFeed && sort === 'new'}
                icon={<Clock className="h-5 w-5" aria-hidden="true" />}
            >
                Latest
            </RailLink>
            <RailLink href="/forum/create" active={false} icon={<Plus className="h-5 w-5" aria-hidden="true" />}>
                Start a discussion
            </RailLink>

            <div className="my-3 border-t border-border" />

            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center justify-between rounded-lg px-3 py-2 text-xs font-semibold uppercase tracking-widest text-muted-foreground hover:bg-muted/60"
            >
                Topics
                <ChevronDown className={`h-4 w-4 transition-transform ${open ? '' : '-rotate-90'}`} aria-hidden="true" />
            </button>

            {open && (
                <div className="space-y-0.5">
                    {topics.map((t) => (
                        <Link
                            key={t.id}
                            href={`/forum/t/${t.slug}`}
                            className={`flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm transition-colors ${
                                activeSlug === t.slug ? 'bg-muted font-semibold' : 'text-foreground/80 hover:bg-muted/60'
                            }`}
                        >
                            <TopicAvatar slug={t.slug} size="md" />
                            <span className="min-w-0 flex-1 truncate">t/{t.slug}</span>
                            {typeof t.posts_count === 'number' && (
                                <span className="text-xs tabular-nums text-muted-foreground">{t.posts_count}</span>
                            )}
                        </Link>
                    ))}
                </div>
            )}
        </nav>
    );
}

export function ForumRightRail({
    topics,
    activeTopic,
}: {
    topics: ForumTopicItem[];
    activeTopic?: ForumTopicItem | null;
}) {
    const popular = [...topics].sort((a, b) => (b.posts_count ?? 0) - (a.posts_count ?? 0)).slice(0, 5);
    const totalPosts = topics.reduce((sum, t) => sum + (t.posts_count ?? 0), 0);
    const discussions = activeTopic ? (activeTopic.posts_count ?? 0) : totalPosts;

    return (
        <div className="space-y-4 py-4">
            <section className="overflow-hidden rounded-2xl bg-muted/50">
                <div className="h-10 bg-gradient-to-r from-primary to-orange-400" />
                <div className="space-y-3 p-4">
                    <div className="flex items-center gap-3">
                        {activeTopic ? (
                            <TopicAvatar slug={activeTopic.slug} size="lg" />
                        ) : (
                            <span className="inline-flex h-12 w-12 items-center justify-center rounded-full bg-primary text-primary-foreground">
                                <Flame className="h-6 w-6" aria-hidden="true" />
                            </span>
                        )}
                        <div className="min-w-0">
                            <h2 className="truncate text-base font-bold">
                                {activeTopic ? `t/${activeTopic.slug}` : 'Community'}
                            </h2>
                            <p className="truncate text-xs text-muted-foreground">
                                {activeTopic ? activeTopic.name : 'Tech, SaaS, launches & good vibes'}
                            </p>
                        </div>
                    </div>
                    <p className="text-sm leading-relaxed text-foreground/80">
                        {activeTopic?.description ??
                            'Discuss AI tools, workflows, launches, and feedback with fellow builders and founders.'}
                    </p>
                    <div className="grid grid-cols-2 gap-2 border-t border-border pt-3">
                        <div>
                            <p className="text-base font-bold tabular-nums">{formatCount(discussions)}</p>
                            <p className="text-xs text-muted-foreground">{discussions === 1 ? 'Discussion' : 'Discussions'}</p>
                        </div>
                        <div>
                            <p className="text-base font-bold tabular-nums">{topics.length}</p>
                            <p className="text-xs text-muted-foreground">Topics</p>
                        </div>
                    </div>
                    <Link
                        href={activeTopic ? `/forum/create?topic=${activeTopic.slug}` : '/forum/create'}
                        className="flex h-9 w-full items-center justify-center gap-1.5 rounded-full bg-primary text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                    >
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        Create Post
                    </Link>
                </div>
            </section>

            {popular.length > 0 && (
                <section className="rounded-2xl bg-muted/50 p-4">
                    <h2 className="mb-3 text-xs font-semibold uppercase tracking-widest text-muted-foreground">
                        Popular topics
                    </h2>
                    <ul className="space-y-1">
                        {popular.map((t) => (
                            <li key={t.id}>
                                <Link
                                    href={`/forum/t/${t.slug}`}
                                    className="flex items-center gap-3 rounded-lg px-1 py-1.5 hover:bg-muted"
                                >
                                    <TopicAvatar slug={t.slug} size="md" />
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">t/{t.slug}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {t.posts_count ?? 0} {(t.posts_count ?? 0) === 1 ? 'post' : 'posts'}
                                        </p>
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className="rounded-2xl bg-muted/50 p-4">
                <h2 className="mb-2 text-xs font-semibold uppercase tracking-widest text-muted-foreground">Community rules</h2>
                <ol className="list-decimal space-y-1.5 pl-4 text-sm text-foreground/80">
                    <li>Be kind and constructive</li>
                    <li>No spam or excessive self-promotion</li>
                    <li>Stay on topic</li>
                    <li>Disclose affiliations with products you post</li>
                </ol>
            </section>
        </div>
    );
}

export function ForumShell({
    left,
    right,
    children,
}: {
    left: ReactNode;
    right: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-[1440px] px-4 sm:px-6 lg:px-8">
            <div className="grid gap-6 lg:grid-cols-[256px_minmax(0,1fr)] xl:grid-cols-[256px_minmax(0,1fr)_316px]">
                <aside className="hidden border-r border-border lg:block">
                    <div className="sticky top-16 max-h-[calc(100vh-4rem)] overflow-y-auto">{left}</div>
                </aside>
                <main className="min-w-0 py-4">{children}</main>
                <aside className="hidden xl:block">
                    <div className="sticky top-16">{right}</div>
                </aside>
            </div>
        </div>
    );
}
