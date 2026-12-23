import { CategoryCardData } from '@/Components/domain/CategoryCard';
import { ProductCardData } from '@/Components/domain/ProductCard';
import { SponsoredCard, SponsoredSlot } from '@/Components/domain/SponsoredSlot';
import { TrendingThread, TrendingThreads } from '@/Components/domain/TrendingThreads';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import { useBranding } from '@/Components/layout/Logo';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    Bell,
    Check,
    Cloud,
    Code2,
    Cpu,
    ExternalLink,
    Eye,
    Globe,
    Landmark,
    Layers,
    MessageSquare,
    MousePointerClick,
    PenTool,
    Sparkles,
    Wrench,
} from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface Feed {
    ranked?: ProductCardData[];
    featured: ProductCardData[];
    trending: Record<'today' | 'week' | 'month' | 'all', ProductCardData[]>;
    todayLaunches: ProductCardData[];
    recent: ProductCardData[];
    topRated: ProductCardData[];
    topThisWeek?: ProductCardData[];
    isoWeekLabel?: string;
    topLastWeek?: ProductCardData[];
    recentlyUpdated?: ProductCardData[];
    categories: CategoryCardData[];
}

interface Listing {
    data: ProductCardData[];
    links: PaginationLink[];
    from: number;
    tab: 'today' | 'week' | 'updated';
    category: string | null;
}

interface HomeStats {
    today_launches_count: number;
    total_products_count: number;
    today_date_label: string;
}

interface UpcomingLaunchItem {
    id: number;
    slug: string;
    name: string;
    logo_url: string | null;
    date_label: string;
    href: string;
}

interface HomeSeo {
    title: string;
    description: string;
    og_image: string | null;
    canonical: string;
}

interface HeroSponsor {
    name: string;
    tagline: string;
    url: string;
    internal_url: string | null;
    logo_url: string | null;
    cta_label: string;
    badge: string;
    dofollow: boolean;
    is_external: boolean;
}

interface Props {
    feed: Feed;
    listing: Listing;
    stats?: HomeStats;
    seo?: HomeSeo;
    heroSponsor?: HeroSponsor | null;
    upcomingLaunches?: UpcomingLaunchItem[];
    popularSearches: string[];
    trendingThreads?: TrendingThread[] | null;
    sponsored?: SponsoredCard[];
}

const iconTones = [
    'bg-[#2563EB] text-white',
    'bg-[#18181B] text-white',
    'bg-[#0F172A] text-white',
    'bg-[#312E81] text-white',
    'bg-[#1E293B] text-white',
    'bg-[#4F46E5] text-white',
    'bg-[#0D9488] text-white',
];

function toneFor(name: string): string {
    let hash = 0;
    for (let i = 0; i < name.length; i++) {
        hash = (hash * 31 + name.charCodeAt(i)) % iconTones.length;
    }
    return iconTones[Math.abs(hash) % iconTones.length];
}

function CategoryIcon({ slug }: { slug: string }) {
    const s = slug.toLowerCase();
    const cls = 'h-3.5 w-3.5 text-muted-foreground';
    if (s.includes('ai') || s.includes('ml') || s.includes('agent')) return <Sparkles className={cls} aria-hidden="true" />;
    if (s.includes('dev') || s.includes('code') || s.includes('api')) return <Wrench className={cls} aria-hidden="true" />;
    if (s.includes('design') || s.includes('creative') || s.includes('video') || s.includes('image')) return <PenTool className={cls} aria-hidden="true" />;
    if (s.includes('saas') || s.includes('cloud') || s.includes('prod')) return <Cloud className={cls} aria-hidden="true" />;
    if (s.includes('fin') || s.includes('pay') || s.includes('biz')) return <Landmark className={cls} aria-hidden="true" />;
    if (s.includes('web') || s.includes('market') || s.includes('seo')) return <Globe className={cls} aria-hidden="true" />;
    if (s.includes('open') || s.includes('git')) return <Code2 className={cls} aria-hidden="true" />;
    if (s.includes('hard') || s.includes('data') || s.includes('infra')) return <Cpu className={cls} aria-hidden="true" />;
    return <Layers className={cls} aria-hidden="true" />;
}

function ProductAvatar({ name, logoUrl, size = 'md' }: { name: string; logoUrl: string | null; size?: 'sm' | 'md' }) {
    const dim = size === 'sm' ? 'h-9 w-9 rounded-lg text-sm' : 'h-12 w-12 rounded-xl text-base';
    if (logoUrl) {
        return <img src={logoUrl} alt={name} className={`${dim} shrink-0 border border-border/60 bg-surface object-cover`} loading="lazy" />;
    }
    return (
        <div
            aria-hidden="true"
            className={`${dim} ${toneFor(name)} flex shrink-0 items-center justify-center font-bold tracking-tight`}
        >
            {name.slice(0, 2).toUpperCase()}
        </div>
    );
}

function FeedRow({ product, rank }: { product: ProductCardData; rank?: number }) {
    const { auth } = usePage().props as unknown as { auth?: { user?: unknown } };
    const [voted, setVoted] = useState(Boolean(product.viewer_voted));
    const [count, setCount] = useState(product.votes_count);
    const [busy, setBusy] = useState(false);

    const toggleVote = async () => {
        if (!auth?.user) {
            router.visit('/login');
            return;
        }
        if (busy) return;
        setBusy(true);
        try {
            if (voted) {
                const res = await axios.delete<{ votes_count?: number }>(`/products/${product.slug}/vote`);
                setVoted(false);
                setCount(res.data?.votes_count ?? Math.max(0, count - 1));
            } else {
                const res = await axios.post<{ votes_count?: number }>(`/products/${product.slug}/vote`);
                setVoted(true);
                setCount(res.data?.votes_count ?? count + 1);
            }
        } finally {
            setBusy(false);
        }
    };

    const realViews = product.views_count ?? 0;
    const realClicks = product.outbound_clicks_count ?? 0;
    const tags = product.tags && product.tags.length > 0
        ? product.tags.slice(0, 2).map((t) => `#${t.name}`)
        : product.category
            ? [`#${product.category.name}`]
            : [];

    return (
        <article className="flex items-center justify-between gap-3 px-4 py-4 transition-colors hover:bg-background/60 sm:gap-4 sm:px-6 sm:py-5">
            <div className="flex min-w-0 items-start gap-3 sm:gap-4">
                {rank !== undefined && (
                    <span className="mt-3 w-5 shrink-0 text-right text-xs font-semibold tabular-nums text-muted-foreground">
                        {rank}
                    </span>
                )}
                <Link href={`/products/${product.slug}`} className="shrink-0">
                    <ProductAvatar name={product.name} logoUrl={product.logo_url} size="md" />
                </Link>

                <div className="min-w-0">
                    <h3 className="truncate text-[15px] font-semibold leading-snug text-foreground">
                        <Link href={`/products/${product.slug}`} className="hover:text-primary transition-colors">
                            {product.name}
                        </Link>
                    </h3>
                    {product.tagline && (
                        <p className="mt-0.5 line-clamp-1 text-[13.5px] text-muted-foreground">{product.tagline}</p>
                    )}

                    <div className="mt-2 flex flex-wrap items-center gap-2.5 text-[12px] text-muted-foreground">
                        {tags.map((tag) => (
                            <span
                                key={tag}
                                className="rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground/75"
                            >
                                {tag}
                            </span>
                        ))}

                        <span className="inline-flex items-center gap-1 tabular-nums" title="Reviews">
                            <MessageSquare className="h-3.5 w-3.5 opacity-70" aria-hidden="true" />
                            {product.reviews_count}
                        </span>

                        <span className="inline-flex items-center gap-1 tabular-nums" title="Product page views">
                            <Eye className="h-3.5 w-3.5 opacity-70" aria-hidden="true" />
                            {realViews.toLocaleString('en-US')}
                        </span>

                        <span className="inline-flex items-center gap-1 tabular-nums" title="Website visits (clicks)">
                            <MousePointerClick className="h-3.5 w-3.5 opacity-70" aria-hidden="true" />
                            {realClicks.toLocaleString('en-US')}
                        </span>
                    </div>
                </div>
            </div>

            <button
                type="button"
                disabled={busy}
                onClick={toggleVote}
                aria-pressed={voted}
                aria-label={voted ? `Remove upvote for ${product.name}` : `Upvote ${product.name}`}
                className={`flex h-[54px] w-[54px] shrink-0 flex-col items-center justify-center gap-0.5 rounded-xl border transition-colors ${
                    voted
                        ? 'border-primary bg-primary-soft text-primary'
                        : 'border-border bg-surface text-foreground hover:border-primary/60'
                }`}
            >
                <span className="text-[10px] leading-none" aria-hidden="true">
                    ▲
                </span>
                <span className="text-[13px] font-semibold tabular-nums">{count}</span>
            </button>
        </article>
    );
}

function SidebarNewsletter() {
    const form = useForm({ email: '' });
    const [done, setDone] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/newsletter', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDone(true);
            },
        });
    };

    return (
        <div id="newsletter" className="p-6">
            <h2 className="mb-3 text-[13.5px] font-semibold text-foreground">Newsletter</h2>
            <form onSubmit={submit} className="flex items-center gap-2">
                <input
                    type="email"
                    required
                    aria-label="Email address"
                    placeholder="Join 24,000+ builders"
                    value={form.data.email}
                    onChange={(e) => {
                        setDone(false);
                        form.setData('email', e.target.value);
                    }}
                    className="h-9 min-w-0 flex-1 rounded-lg border border-border bg-surface px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                />
                <button
                    type="submit"
                    disabled={form.processing}
                    className="h-9 shrink-0 rounded-lg bg-primary px-3.5 text-[12.5px] font-semibold text-primary-foreground transition-colors hover:bg-primary-hover disabled:opacity-60"
                >
                    Subscribe
                </button>
            </form>
            {form.errors.email && <p className="mt-2 text-xs text-destructive">{form.errors.email}</p>}
            {done && <p className="mt-2 text-xs text-success">Check your inbox to confirm your subscription.</p>}
            <Link href="/newsletter/sponsor" className="mt-3 inline-block text-xs font-medium text-muted-foreground hover:text-primary">
                Sponsor the newsletter →
            </Link>
        </div>
    );
}

export default function Home({ feed, listing, stats, seo, heroSponsor = null, upcomingLaunches = [], sponsored = [], trendingThreads = [] }: Props) {
    const { name } = useBranding();
    const { data: visibleItems, tab: feedTab, category: selectedCategory } = listing;
    const [notifiedIds, setNotifiedIds] = useState<Record<number, boolean>>({});

    // Deterministic ranked feed ordered by Votes (10x) + Site Clicks (3x) + Views (1x) from backend.
    const allFeedItems = useMemo(() => {
        const seen = new Set<number>();
        const merged: ProductCardData[] = [];
        for (const list of [feed.ranked ?? [], feed.todayLaunches, feed.featured, feed.recent, feed.topRated]) {
            for (const item of list) {
                if (!seen.has(item.id)) {
                    seen.add(item.id);
                    merged.push(item);
                }
            }
        }
        return merged;
    }, [feed]);

    // Tabs and categories are filtered on the server, so the numbered pages cover every matching product.
    const show = (tab: Listing['tab'], category: string | null) =>
        router.get('/', { ...(tab !== 'today' && { list: tab }), ...(category && { category }) }, { preserveScroll: true, preserveState: true });

    // Trending Today sidebar: always display a ranked top 3 (today -> week -> all -> feed).
    const trendingItems = useMemo(() => {
        const seen = new Set<number>();
        const top: ProductCardData[] = [];
        for (const list of [feed.trending.today, feed.trending.week, feed.trending.all, allFeedItems]) {
            for (const item of list) {
                if (!seen.has(item.id)) {
                    seen.add(item.id);
                    top.push(item);
                    if (top.length === 3) return top;
                }
            }
        }
        return top;
    }, [feed.trending, allFeedItems]);

    const todayLaunchesCount = stats?.today_launches_count ?? visibleItems.length;
    const totalProductsCount = stats?.total_products_count ?? allFeedItems.length;
    const todayDateLabel = stats?.today_date_label ?? new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric' });

    const toggleNotify = (id: number) => {
        setNotifiedIds((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    const pageTitle = seo?.title || `${name} — Discover the Best Micro-SaaS & AI Tools`;
    const pageDescription =
        seo?.description ||
        'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.';

    return (
        <PublicLayout>
            <Head title={pageTitle}>
                <meta head-key="description" name="description" content={pageDescription} />
                {seo?.canonical && <link head-key="canonical" rel="canonical" href={seo.canonical} />}
                <meta head-key="og:type" property="og:type" content="website" />
                <meta head-key="og:title" property="og:title" content={pageTitle} />
                <meta head-key="og:description" property="og:description" content={pageDescription} />
                {seo?.canonical && <meta head-key="og:url" property="og:url" content={seo.canonical} />}
                {seo?.og_image && <meta head-key="og:image" property="og:image" content={seo.og_image} />}
                <meta head-key="twitter:title" name="twitter:title" content={pageTitle} />
                <meta head-key="twitter:description" name="twitter:description" content={pageDescription} />
                {seo?.og_image && <meta head-key="twitter:image" name="twitter:image" content={seo.og_image} />}
            </Head>

            {/* Hero Band */}
            <section className="border-b border-border bg-background">
                <div className="mx-auto w-full max-w-[1440px] px-4 py-8 sm:px-6 sm:py-11 lg:px-8 xl:px-10">
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                        <div className="max-w-xl">
                            <span className="inline-block rounded-md bg-muted px-2.5 py-1 text-[11px] font-semibold tracking-tight text-muted-foreground">
                                {name}
                            </span>
                            <h1 className="mt-3 text-[30px] font-bold leading-[1.14] tracking-[-0.025em] text-foreground sm:text-[36px]">
                                Discover the tomorrow of software.
                                <br />
                                Today.
                            </h1>
                            <p className="mt-3 text-[13.5px] text-muted-foreground">
                                {todayLaunchesCount.toLocaleString('en-US')} new launches today &middot; {totalProductsCount.toLocaleString('en-US')} total products
                            </p>
                        </div>

                        {/* Hero Sponsored / Paid Link Spotlight Slot (1 Product) */}
                        <div className="w-full lg:w-[400px] xl:w-[440px] shrink-0">
                            {heroSponsor ? (
                                <div className="rounded-xl border border-primary/25 bg-surface p-4 shadow-sm transition-shadow hover:shadow-md">
                                    <div className="mb-2.5 flex items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-semibold text-primary">
                                            <Sparkles className="h-3 w-3" aria-hidden="true" />
                                            {heroSponsor.badge}
                                        </span>
                                        <Link
                                            href="/contact"
                                            className="text-[11px] text-muted-foreground hover:text-foreground hover:underline"
                                        >
                                            Advertise here
                                        </Link>
                                    </div>
                                    <div className="flex items-start gap-3.5">
                                        <a
                                            href={heroSponsor.url}
                                            target="_blank"
                                            rel={heroSponsor.dofollow ? 'noopener' : 'noopener noreferrer sponsored'}
                                            className="shrink-0"
                                        >
                                            <ProductAvatar name={heroSponsor.name} logoUrl={heroSponsor.logo_url} size="md" />
                                        </a>
                                        <div className="min-w-0 flex-1">
                                            <a
                                                href={heroSponsor.url}
                                                target="_blank"
                                                rel={heroSponsor.dofollow ? 'noopener' : 'noopener noreferrer sponsored'}
                                                className="block truncate text-[15px] font-semibold text-foreground hover:text-primary"
                                            >
                                                {heroSponsor.name}
                                            </a>
                                            {heroSponsor.tagline && (
                                                <p className="mt-0.5 line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                                                    {heroSponsor.tagline}
                                                </p>
                                            )}
                                            <div className="mt-2.5 flex items-center gap-3">
                                                <a
                                                    href={heroSponsor.url}
                                                    target="_blank"
                                                    rel={heroSponsor.dofollow ? 'noopener' : 'noopener noreferrer sponsored'}
                                                    className="inline-flex items-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground transition-colors hover:bg-primary-hover"
                                                >
                                                    {heroSponsor.cta_label}
                                                    <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                                </a>
                                                {heroSponsor.internal_url && (
                                                    <Link
                                                        href={heroSponsor.internal_url}
                                                        className="text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                                                    >
                                                        Details
                                                    </Link>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <div className="rounded-xl border border-dashed border-border bg-surface/60 p-4">
                                    <div className="mb-1.5 flex items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-0.5 text-[11px] font-semibold text-primary">
                                            <Sparkles className="h-3 w-3" aria-hidden="true" />
                                            Featured Sponsor Spot
                                        </span>
                                        <span className="text-[11px] text-muted-foreground">1 slot available</span>
                                    </div>
                                    <p className="text-sm font-semibold text-foreground">
                                        Put your Micro-SaaS in front of founders &amp; buyers
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Pin your product or paid link at the top of the homepage for maximum visibility and clicks.
                                    </p>
                                    <div className="mt-3">
                                        <Link
                                            href="/contact"
                                            className="inline-flex items-center gap-1.5 rounded-md border border-primary/40 bg-primary/5 px-3 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary hover:text-primary-foreground"
                                        >
                                            Sponsor this spot
                                            <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                        </Link>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </section>

            {/* Category Filter Pills Band */}
            {feed.categories.length > 0 && (
                <section aria-label="Categories" className="border-b border-border bg-background">
                    <div className="mx-auto w-full max-w-[1440px] px-4 py-3.5 sm:px-6 lg:px-8 xl:px-10">
                        <div className="flex flex-wrap items-center gap-2">
                            {feed.categories.slice(0, 8).map((cat) => {
                                const active = selectedCategory === cat.slug;
                                return (
                                    <button
                                        key={cat.id}
                                        type="button"
                                        onClick={() => show(feedTab, active ? null : cat.slug)}
                                        className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-[12.5px] font-medium transition-colors ${
                                            active
                                                ? 'border-primary bg-primary-soft text-primary'
                                                : 'border-border bg-surface text-foreground/85 hover:border-foreground/25 hover:text-foreground'
                                        }`}
                                    >
                                        <CategoryIcon slug={cat.slug} />
                                        <span>{cat.name}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                </section>
            )}

            {/* Optional Sponsored Strip (only renders when monetization is enabled & placements exist) */}
            {sponsored.length > 0 && (
                <div className="mx-auto w-full max-w-[1440px] px-4 pt-5 sm:px-6 lg:px-8 xl:px-10">
                    <SponsoredSlot items={sponsored} />
                </div>
            )}

            {/* Main 2-Column Editorial Grid */}
            <div className="mx-auto w-full max-w-[1440px] px-4 sm:px-6 lg:px-8 xl:px-10">
                <div className="grid grid-cols-1 border-x border-b border-border bg-surface lg:grid-cols-[1fr_340px] xl:grid-cols-[1fr_380px]">
                    {/* Left Column: Today's Feed */}
                    <section id="products" aria-labelledby="today-feed-heading" className="min-w-0 scroll-mt-20">
                        {/* Names the feed for screen readers and keeps the outline h1 > h2 > h3 (the tabs are buttons). */}
                        <h2 id="today-feed-heading" className="sr-only">
                            {feedTab === 'week' ? 'Top products this week' : feedTab === 'updated' ? 'Recently updated products' : "Today's product launches"}
                        </h2>
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-6 py-3">
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => show('today', selectedCategory)}
                                    className={`rounded-md px-2.5 py-1 text-[13px] font-semibold transition-colors ${
                                        feedTab === 'today'
                                            ? 'bg-primary-soft text-primary'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {selectedCategory
                                        ? `${feed.categories.find((c) => c.slug === selectedCategory)?.name ?? selectedCategory} — ${todayDateLabel}`
                                        : `Today — ${todayDateLabel}`}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => show('week', selectedCategory)}
                                    className={`rounded-md px-2.5 py-1 text-[13px] font-semibold transition-colors ${
                                        feedTab === 'week'
                                            ? 'bg-primary-soft text-primary'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Top This Week{feed.isoWeekLabel ? ` (${feed.isoWeekLabel})` : ''}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => show('updated', selectedCategory)}
                                    className={`rounded-md px-2.5 py-1 text-[13px] font-semibold transition-colors ${
                                        feedTab === 'updated'
                                            ? 'bg-primary-soft text-primary'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Recently Updated
                                </button>
                            </div>
                            {selectedCategory && (
                                <button
                                    type="button"
                                    onClick={() => show(feedTab, null)}
                                    className="text-xs font-medium text-primary hover:underline"
                                >
                                    Clear filter
                                </button>
                            )}
                        </div>

                        {visibleItems.length === 0 ? (
                            <div className="px-6 py-16 text-center">
                                <p className="text-sm font-medium text-foreground">No products in this category yet.</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Try clearing the filter or explore the full directory.
                                </p>
                                <div className="mt-4 flex justify-center gap-3">
                                    {selectedCategory && (
                                        <button
                                            type="button"
                                            onClick={() => show(feedTab, null)}
                                            className="rounded-lg border border-border px-3 py-1.5 text-xs font-medium hover:bg-muted"
                                        >
                                            Show all products
                                        </button>
                                    )}
                                    <Link
                                        href="/submit"
                                        className="rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground hover:bg-primary-hover"
                                    >
                                        Submit a product
                                    </Link>
                                </div>
                            </div>
                        ) : (
                            <div className="divide-y divide-border">
                                {visibleItems.map((product, idx) => (
                                    <FeedRow key={product.id} product={product} rank={listing.from + idx} />
                                ))}
                            </div>
                        )}
                        <Pagination links={listing.links} preserveScroll={false} className="border-t border-border px-4 py-5" />
                    </section>

                    {/* Right Sidebar */}
                    <aside className="divide-y divide-border border-t border-border lg:border-l lg:border-t-0">
                        {/* Trending Today */}
                        <div className="p-6">
                            <h2 className="mb-4 text-[13.5px] font-semibold text-foreground">Trending Today</h2>
                            <ol className="space-y-4">
                                {trendingItems.map((item, idx) => (
                                    <li key={item.id} className="flex items-center gap-3">
                                        <span className="w-3.5 shrink-0 text-xs font-medium text-muted-foreground">{idx + 1}</span>
                                        <Link href={`/products/${item.slug}`} className="shrink-0">
                                            <ProductAvatar name={item.name} logoUrl={item.logo_url} size="sm" />
                                        </Link>
                                        <div className="min-w-0 flex-1">
                                            <Link
                                                href={`/products/${item.slug}`}
                                                className="block truncate text-[13.5px] font-semibold text-foreground hover:text-primary"
                                            >
                                                {item.name}
                                            </Link>
                                            <div className="mt-0.5 flex items-center gap-2.5 text-[11px] text-muted-foreground">
                                                <span className="inline-flex items-center gap-1 tabular-nums" title="Website clicks">
                                                    <MousePointerClick className="h-3 w-3 opacity-70" aria-hidden="true" />
                                                    {(item.outbound_clicks_count ?? 0).toLocaleString('en-US')}
                                                </span>
                                                <span className="inline-flex items-center gap-1 tabular-nums" title="Page views">
                                                    <Eye className="h-3 w-3 opacity-70" aria-hidden="true" />
                                                    {(item.views_count ?? 0).toLocaleString('en-US')}
                                                </span>
                                            </div>
                                        </div>
                                        <Link
                                            href={`/products/${item.slug}`}
                                            className="inline-flex shrink-0 items-center gap-1 rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-semibold tabular-nums text-foreground transition-colors hover:border-primary/60"
                                        >
                                            <span className="text-[9px]" aria-hidden="true">
                                                ▲
                                            </span>
                                            {item.votes_count}
                                        </Link>
                                    </li>
                                ))}
                            </ol>
                        </div>

                        {/* Trending Discussions (null when the forum is disabled) */}
                        {trendingThreads !== null && <TrendingThreads threads={trendingThreads} />}

                        {/* Upcoming Launches */}
                        <div className="p-6">
                            <h2 className="mb-4 text-[13.5px] font-semibold text-foreground">Upcoming Launches</h2>
                            <ul className="space-y-3.5">
                                {upcomingLaunches.map((item) => {
                                    const notified = Boolean(notifiedIds[item.id]);
                                    return (
                                        <li key={item.id} className="flex items-center gap-3">
                                            <Link href={item.href} className="shrink-0">
                                                <ProductAvatar name={item.name} logoUrl={item.logo_url} size="sm" />
                                            </Link>
                                            <div className="min-w-0 flex-1">
                                                <Link
                                                    href={item.href}
                                                    className="block truncate text-[13.5px] font-semibold text-foreground hover:text-primary"
                                                >
                                                    {item.name}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">{item.date_label}</p>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => toggleNotify(item.id)}
                                                className={`inline-flex shrink-0 items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-[11.5px] font-medium transition-colors ${
                                                    notified
                                                        ? 'border-primary bg-primary text-primary-foreground'
                                                        : 'border-[#F5C2B0] bg-[#FFF8F5] text-[#E05224] hover:bg-[#FFEDE6]'
                                                }`}
                                            >
                                                {notified ? (
                                                    <>
                                                        <Check className="h-3 w-3" aria-hidden="true" />
                                                        Notified
                                                    </>
                                                ) : (
                                                    <>
                                                        <Bell className="h-3 w-3" aria-hidden="true" />
                                                        Notify Me
                                                    </>
                                                )}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>

                        {/* Newsletter */}
                        <SidebarNewsletter />
                    </aside>
                </div>

                {/* Top Products Last Week */}
                {(feed.topLastWeek?.length ?? 0) > 0 && (
                    <section aria-labelledby="top-last-week-heading" className="mt-8 overflow-hidden rounded-xl border border-border bg-surface">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-6 py-4">
                            <div>
                                <h2 id="top-last-week-heading" className="text-[15px] font-semibold text-foreground">
                                    Top Products Last Week
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Most upvoted launches from the past 7 days
                                </p>
                            </div>
                            <Link
                                href="/discover?sort=trending"
                                className="text-xs font-medium text-primary hover:underline"
                            >
                                View all products →
                            </Link>
                        </div>

                        <div className="grid divide-y divide-border sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-3">
                            {(feed.topLastWeek ?? []).slice(0, 6).map((item, idx) => (
                                <div
                                    key={item.id}
                                    className="flex items-start justify-between gap-3 border-border p-5 transition-colors hover:bg-background/60 sm:border-b sm:border-r"
                                >
                                    <div className="flex min-w-0 items-start gap-3">
                                        <span className="mt-1 w-5 shrink-0 text-xs font-semibold tabular-nums text-muted-foreground">
                                            #{idx + 1}
                                        </span>
                                        <Link href={`/products/${item.slug}`} className="shrink-0">
                                            <ProductAvatar name={item.name} logoUrl={item.logo_url} size="sm" />
                                        </Link>
                                        <div className="min-w-0">
                                            <Link
                                                href={`/products/${item.slug}`}
                                                className="block truncate text-[14px] font-semibold text-foreground hover:text-primary"
                                            >
                                                {item.name}
                                            </Link>
                                            {item.tagline && (
                                                <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                                    {item.tagline}
                                                </p>
                                            )}
                                            {item.category && (
                                                <span className="mt-2 inline-block rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground/75">
                                                    #{item.category.name}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <Link
                                        href={`/products/${item.slug}`}
                                        className={`inline-flex shrink-0 flex-col items-center justify-center rounded-lg border px-2.5 py-1.5 text-xs font-semibold tabular-nums transition-colors ${
                                            item.viewer_voted
                                                ? 'border-primary bg-primary-soft text-primary'
                                                : 'border-border bg-surface text-foreground hover:border-primary/60'
                                        }`}
                                    >
                                        <span className="text-[9px] leading-none" aria-hidden="true">
                                            ▲
                                        </span>
                                        <span>{item.votes_count}</span>
                                    </Link>
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
