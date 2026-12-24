import { formatDateTime } from '@/lib/format';
import { BookmarkButton } from '@/Components/domain/BookmarkButton';
import Breadcrumbs, { Crumb } from '@/Components/seo/Breadcrumbs';
import { label } from '@/Components/domain/FilterSidebar';
import { ProductCardData } from '@/Components/domain/ProductCard';
import { UpvoteButton } from '@/Components/domain/UpvoteButton';
import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { FOUNDER_BADGE_MAP } from '@/lib/founderBadges';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import {
    BarChart3,
    Calendar,
    Check,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
    FolderPlus,
    Globe,
    ImagePlus,
    Loader2,
    MessageSquare,
    Share2,
    Star,
    Tag,
    Trash2,
    Users,
    X,
} from 'lucide-react';
import { RecentlyViewed } from '@/Components/domain/RecentlyViewed';
import { recordProductView } from '@/lib/recentlyViewed';
import { useEffect, useRef, useState } from 'react';
import { ChangelogEntry, LinkedForumDiscussion, LinkedForumThread, ProductChangelogsPanel } from './partials/ProductChangelogAndForum';
import { ProductCommentNode, ProductComments } from './partials/ProductComments';
import { Reviews, ReviewsProps } from './partials/Reviews';

interface ProductDetail extends ProductCardData {
    description: string | null;
    product_type: string;
    published_at: string | null;
    created_at: string | null;
    rank?: number;
    categories: { name: string; slug: string }[];
    tags: { name: string; slug: string }[];
    founders?: string[];
    tech_stack?: string[];
    indie_tags?: string[];
    alternatives_to?: string[];
    /** The "Best X Alternatives" pages of the tools above; the server owns the slugs. */
    alternative_links?: { name: string; slug: string }[];
    tool_page?: string | null;
    is_unique?: boolean;
    uptime?: { status: 'up' | 'down' | 'unknown'; uptime_30d: number | null; last_checked_at: string | null } | null;
    starting_price?: string | null;
    affiliate_commission?: string | null;
    last_verified_at?: string | null;
    backlink_verified_at?: string | null;
    dofollow_enabled?: boolean;
    badge_svg_url?: string;
    og_card_url?: string;
    status_badges?: string[];
    features: { id: number; title: string; description: string | null }[];
    images: { id: number; url: string | null; alt: string | null }[];
    links: { id: number; label: string; url: string; type: string | null }[];
    owner: { username: string; name: string } | null;
    viewer_bookmarked?: boolean;
}

function hostname(url: string): string {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}

function launchYear(iso: string | null): string | null {
    if (!iso) return null;
    return String(new Date(iso).getUTCFullYear());
}

const socialTypes = ['twitter', 'x', 'linkedin', 'github', 'facebook', 'youtube', 'discord'];

interface ShowProps {
    product: ProductDetail;
    comments?: ProductCommentNode[];
    changelogs?: ChangelogEntry[];
    can_post_changelog?: boolean;
    gallery_upload_url?: string | null;
    delete_image_base_url?: string | null;
    linked_forum_thread?: LinkedForumThread | null;
    similar: ProductCardData[];
    seo: {
        title?: string;
        description?: string;
        canonical: string;
        robots?: string;
        og?: { title: string; description: string; url: string; type: string; image?: string };
        breadcrumbs?: Crumb[];
    };
    structured_data: Record<string, unknown>;
    reviews: ReviewsProps['reviews'];
    my_review: ReviewsProps['myReview'];
    review_summary: ReviewsProps['summary'];
    review_viewer: ReviewsProps['viewer'];
}

/** JSON-LD must not be able to close its own <script> element. */

type TabKey = 'overview' | 'changelog' | 'reviews' | 'features' | 'pricing';

export default function Show({
    product,
    comments = [],
    changelogs = [],
    can_post_changelog = false,
    gallery_upload_url = null,
    delete_image_base_url = null,
    linked_forum_thread = null,
    similar,
    seo,
    structured_data,
    reviews,
    my_review,
    review_summary,
    review_viewer,
}: ShowProps) {
    useEffect(() => {
        recordProductView(product);
        // Re-record only when navigating to a different product.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [product.slug]);

    const [activeTab, setActiveTab] = useState<TabKey>('overview');
    const [slideIdx, setSlideIdx] = useState(0);
    const [copied, setCopied] = useState(false);
    const [lightboxIdx, setLightboxIdx] = useState<number | null>(null);
    const [galleryImages, setGalleryImages] = useState<{ id: number; url: string; alt: string | null }[]>(
        product.images.filter((i): i is { id: number; url: string; alt: string | null } => Boolean(i.url)),
    );
    const [uploadingShot, setUploadingShot] = useState(false);
    const [shotError, setShotError] = useState<string | null>(null);
    const galleryFileRef = useRef<HTMLInputElement>(null);

    const social = product.links.filter((l) => l.type && socialTypes.includes(l.type.toLowerCase()));
    const pricing = product.pricing_model ? label(product.pricing_model) : 'Unknown';
    const year = launchYear(product.published_at ?? product.created_at);

    const handleUploadMoreShots = async (files: FileList | null) => {
        if (!files || files.length === 0 || !gallery_upload_url) return;
        setShotError(null);
        setUploadingShot(true);
        try {
            for (const file of Array.from(files)) {
                const fd = new FormData();
                fd.append('file', file);
                const res = await axios.post<{ id?: number | null; url?: string | null; alt?: string | null }>(gallery_upload_url, fd, {
                    headers: { Accept: 'application/json' },
                });
                if (res.data?.id && res.data?.url) {
                    setGalleryImages((prev) => [
                        ...prev,
                        { id: res.data.id!, url: res.data.url!, alt: res.data.alt ?? `${product.name} screenshot` },
                    ]);
                }
            }
        } catch (err: unknown) {
            const msg =
                axios.isAxiosError(err) && err.response?.data?.errors?.file?.[0]
                    ? String(err.response.data.errors.file[0])
                    : 'Could not upload screenshot. Try PNG, JPEG, WebP, or SVG.';
            setShotError(msg);
        } finally {
            setUploadingShot(false);
            if (galleryFileRef.current) galleryFileRef.current.value = '';
        }
    };

    const handleDeleteShot = async (imageId: number) => {
        if (!delete_image_base_url) return;
        setShotError(null);
        try {
            await axios.delete(`${delete_image_base_url}/${imageId}`, { headers: { Accept: 'application/json' } });
            setGalleryImages((prev) => {
                const next = prev.filter((img) => img.id !== imageId);
                setSlideIdx((cur) => Math.min(cur, Math.max(0, next.length - 2)));
                return next;
            });
        } catch {
            setShotError('Could not remove screenshot.');
        }
    };

    const handleShare = () => {
        if (typeof window !== 'undefined' && navigator.clipboard) {
            navigator.clipboard.writeText(window.location.href);
            setCopied(true);
            setTimeout(() => setCopied(false), 1800);
        }
    };

    const tabs: { key: TabKey; label: string }[] = [
        { key: 'overview', label: 'Overview' },
        { key: 'changelog', label: `Changelog / Updates${changelogs.length > 0 ? ` (${changelogs.length})` : ''}` },
        { key: 'reviews', label: `Reviews${product.reviews_count > 0 ? ` (${product.reviews_count})` : ''}` },
        { key: 'features', label: 'Features' },
        { key: 'pricing', label: 'Pricing' },
    ];

    return (
        <PublicLayout>
            <Head title={seo.title ?? product.name}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                {Boolean(seo.description ?? product.tagline) && (
                    <meta head-key="description" name="description" content={seo.description ?? product.tagline ?? ''} />
                )}
                {seo.og && <meta head-key="og:title" property="og:title" content={seo.og.title} />}
                {seo.og && <meta head-key="og:description" property="og:description" content={seo.og.description} />}
                {seo.og && <meta head-key="og:url" property="og:url" content={seo.og.url} />}
                {seo.og && <meta head-key="og:type" property="og:type" content={seo.og.type} />}
                {Boolean(seo.og?.image) && <meta head-key="og:image" property="og:image" content={seo.og!.image} />}
            </Head>

            <div className="mx-auto w-full max-w-[1440px] px-4 py-6 sm:px-6 sm:py-8 lg:px-8 xl:px-10">
                <div className="grid grid-cols-1 gap-8 lg:grid-cols-[1fr_320px] xl:grid-cols-[1fr_360px] xl:gap-12">
                    {/* LEFT MAIN COLUMN */}
                    <div className="min-w-0 space-y-6">
                        <Breadcrumbs items={seo.breadcrumbs} />
                        {/* Header Row — Visit Website / Bookmark / Upvote button area preserved */}
                        <header className="flex flex-col gap-4 sm:flex-row sm:items-start">
                            {product.logo_url ? (
                                <img
                                    src={product.logo_url}
                                    alt={product.name}
                                    className="h-16 w-16 shrink-0 rounded-xl border border-border bg-surface object-cover"
                                />
                            ) : (
                                <div
                                    aria-hidden="true"
                                    className="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl bg-[#18181B] text-2xl font-bold text-white"
                                >
                                    {product.name.slice(0, 2).toUpperCase()}
                                </div>
                            )}

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-bold tracking-tight text-foreground">{product.name}</h1>
                                    {product.is_featured && (
                                        <span className="rounded-full bg-primary-soft px-2.5 py-0.5 text-[11px] font-semibold text-primary">
                                            Featured
                                        </span>
                                    )}
                                </div>
                                {product.tagline && (
                                    <p className="mt-1 text-[15px] text-muted-foreground">{product.tagline}</p>
                                )}
                                <div className="mt-2 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                    {product.categories[0] && (
                                        <Link
                                            href={`/categories/${product.categories[0].slug}`}
                                            className="inline-flex items-center gap-1 font-medium text-foreground/80 hover:text-primary"
                                        >
                                            {product.categories[0].name}
                                        </Link>
                                    )}
                                    <span className="inline-flex items-center gap-1">
                                        <Star className="h-3.5 w-3.5 text-amber-500" aria-hidden="true" />
                                        {product.rating_avg !== null
                                            ? `${product.rating_avg.toFixed(1)} (${product.reviews_count} reviews)`
                                            : 'No ratings yet'}
                                    </span>
                                </div>
                            </div>

                            {/* Unchanged Visit Website / Bookmark / Upvote action area */}
                            <div className="flex shrink-0 flex-wrap items-center gap-2">
                                <BookmarkButton slug={product.slug} bookmarked={product.viewer_bookmarked} size="lg" />
                                <UpvoteButton
                                    slug={product.slug}
                                    count={product.votes_count}
                                    voted={product.viewer_voted}
                                    size="lg"
                                />
                                {product.website_url && (
                                    <Button asChild size="lg">
                                        <a
                                            href={`/go/${encodeURIComponent(product.slug)}`}
                                            target="_blank"
                                            rel="noopener noreferrer nofollow"
                                        >
                                            Visit Website
                                            <ExternalLink className="h-4 w-4" aria-hidden="true" />
                                            <span className="sr-only"> (opens in a new tab)</span>
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </header>

                        {/* Description paragraph */}
                        {product.description && (
                            <p className="whitespace-pre-line text-[14.5px] leading-relaxed text-foreground/85">
                                {product.description}
                            </p>
                        )}

                        {/* Clean Pill Sub-Navigation Tabs */}
                        <div className="flex flex-wrap items-center gap-1.5 border-b border-border pb-3" role="tablist">
                            {tabs.map((t) => (
                                <button
                                    key={t.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={activeTab === t.key}
                                    onClick={() => setActiveTab(t.key)}
                                    className={`rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors ${
                                        activeTab === t.key
                                            ? 'bg-muted text-foreground'
                                            : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                                    }`}
                                >
                                    {t.label}
                                </button>
                            ))}
                            <Link
                                href={`/products/${product.slug}/alternatives`}
                                className="rounded-full px-3.5 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
                            >
                                Alternatives
                            </Link>
                        </div>

                        {/* OVERVIEW TAB */}
                        {activeTab === 'overview' && (
                            <div className="space-y-6">
                                {/* Screenshots Carousel Strip + Inline Add Screenshot for Owner/Admin */}
                                {(galleryImages.length > 0 || gallery_upload_url) && (
                                    <div className="relative space-y-3">
                                        {gallery_upload_url && (
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-xs font-medium text-muted-foreground">
                                                    Screenshots ({galleryImages.length} / 8)
                                                </span>
                                                <div>
                                                    <input
                                                        ref={galleryFileRef}
                                                        type="file"
                                                        multiple
                                                        accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                                        className="sr-only"
                                                        onChange={(e) => handleUploadMoreShots(e.target.files)}
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="secondary"
                                                        disabled={uploadingShot || galleryImages.length >= 8}
                                                        onClick={() => galleryFileRef.current?.click()}
                                                    >
                                                        {uploadingShot ? (
                                                            <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                                        ) : (
                                                            <ImagePlus className="h-3.5 w-3.5" aria-hidden="true" />
                                                        )}
                                                        {uploadingShot ? 'Uploading...' : 'Add screenshot'}
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                        {shotError && <p className="text-xs text-destructive">{shotError}</p>}

                                        {galleryImages.length > 0 && (
                                            <div className={galleryImages.length === 1 ? 'grid grid-cols-1' : 'grid grid-cols-1 gap-4 sm:grid-cols-2'}>
                                                {galleryImages.slice(slideIdx, slideIdx + 2).map((img, localIdx) => {
                                                    const absIdx = slideIdx + localIdx;
                                                    return (
                                                        <div
                                                            key={img.id}
                                                            className="group relative overflow-hidden rounded-xl border border-border bg-surface"
                                                        >
                                                            <button
                                                                type="button"
                                                                onClick={() => setLightboxIdx(absIdx)}
                                                                className="block w-full text-left"
                                                                aria-label={`View screenshot ${absIdx + 1} full size`}
                                                            >
                                                                <img
                                                                    src={img.url}
                                                                    alt={img.alt ?? `${product.name} screenshot`}
                                                                    loading="lazy"
                                                                    className={galleryImages.length === 1 ? 'max-h-[460px] w-full bg-surface object-contain' : 'aspect-[16/10] w-full object-cover'}
                                                                />
                                                            </button>
                                                            {delete_image_base_url && (
                                                                <button
                                                                    type="button"
                                                                    aria-label="Delete screenshot"
                                                                    onClick={() => handleDeleteShot(img.id)}
                                                                    className="absolute right-2 top-2 rounded-full bg-black/70 p-1.5 text-white opacity-0 transition-opacity hover:bg-destructive group-hover:opacity-100"
                                                                >
                                                                    <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                                                </button>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}

                                        {galleryImages.length > 2 && (
                                            <div className="mt-3 flex items-center justify-center gap-3">
                                                <button
                                                    type="button"
                                                    aria-label="Previous screenshots"
                                                    disabled={slideIdx === 0}
                                                    onClick={() => setSlideIdx((i) => Math.max(0, i - 1))}
                                                    className="rounded-full border border-border bg-surface p-1 text-muted-foreground hover:text-foreground disabled:opacity-40"
                                                >
                                                    <ChevronLeft className="h-4 w-4" />
                                                </button>
                                                <div className="flex items-center gap-1.5">
                                                    {galleryImages.map((img, idx) => (
                                                        <button
                                                            key={img.id}
                                                            type="button"
                                                            aria-label={`Screenshot ${idx + 1}`}
                                                            onClick={() => setSlideIdx(Math.min(idx, Math.max(0, galleryImages.length - 2)))}
                                                            className={`h-1.5 w-1.5 rounded-full transition-colors ${
                                                                idx >= slideIdx && idx < slideIdx + 2 ? 'bg-primary' : 'bg-border'
                                                            }`}
                                                        />
                                                    ))}
                                                </div>
                                                <button
                                                    type="button"
                                                    aria-label="Next screenshots"
                                                    disabled={slideIdx >= galleryImages.length - 2}
                                                    onClick={() => setSlideIdx((i) => Math.min(galleryImages.length - 2, i + 1))}
                                                    className="rounded-full border border-border bg-surface p-1 text-muted-foreground hover:text-foreground disabled:opacity-40"
                                                >
                                                    <ChevronRight className="h-4 w-4" />
                                                </button>
                                            </div>
                                        )}

                                        {/* Lightbox modal */}
                                        {lightboxIdx !== null && galleryImages[lightboxIdx] && (
                                            <div
                                                className="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4"
                                                onClick={() => setLightboxIdx(null)}
                                            >
                                                <button
                                                    type="button"
                                                    aria-label="Close preview"
                                                    onClick={() => setLightboxIdx(null)}
                                                    className="absolute right-4 top-4 rounded-full bg-white/15 p-2 text-white hover:bg-white/25"
                                                >
                                                    <X className="h-5 w-5" />
                                                </button>
                                                {galleryImages.length > 1 && (
                                                    <button
                                                        type="button"
                                                        aria-label="Previous image"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setLightboxIdx((i) => (i === null ? 0 : (i - 1 + galleryImages.length) % galleryImages.length));
                                                        }}
                                                        className="absolute left-4 rounded-full bg-white/15 p-2 text-white hover:bg-white/25"
                                                    >
                                                        <ChevronLeft className="h-6 w-6" />
                                                    </button>
                                                )}
                                                <img
                                                    src={galleryImages[lightboxIdx].url}
                                                    alt={galleryImages[lightboxIdx].alt ?? `${product.name} screenshot`}
                                                    onClick={(e) => e.stopPropagation()}
                                                    className="max-h-[88vh] max-w-[92vw] rounded-lg object-contain shadow-2xl"
                                                />
                                                {galleryImages.length > 1 && (
                                                    <button
                                                        type="button"
                                                        aria-label="Next image"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            setLightboxIdx((i) => (i === null ? 0 : (i + 1) % galleryImages.length));
                                                        }}
                                                        className="absolute right-4 rounded-full bg-white/15 p-2 text-white hover:bg-white/25"
                                                    >
                                                        <ChevronRight className="h-6 w-6" />
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                )}

                                {/* Pricing & Launch Tags Strip */}
                                <div className="space-y-2 text-xs text-muted-foreground">
                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <span className="rounded-md bg-muted px-2.5 py-1 font-semibold text-foreground">
                                            {pricing}
                                            {product.starting_price ? ` · From ${product.starting_price}` : ''}
                                        </span>
                                        {product.affiliate_commission && (
                                            <span className="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 font-medium text-emerald-700 dark:text-emerald-300">
                                                Affiliate: {product.affiliate_commission}
                                            </span>
                                        )}
                                        {product.uptime && product.uptime.status !== 'unknown' && (
                                            <span
                                                className={`inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 font-semibold ${
                                                    product.uptime.status === 'up'
                                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                        : 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
                                                }`}
                                                title={product.uptime.last_checked_at ? `Last checked ${formatDateTime(product.uptime.last_checked_at)}` : undefined}
                                            >
                                                <span
                                                    aria-hidden="true"
                                                    className={`h-2 w-2 rounded-full ${product.uptime.status === 'up' ? 'bg-emerald-500' : 'bg-red-500'}`}
                                                />
                                                Status: {product.uptime.status === 'up' ? 'UP' : 'DOWN'}
                                                {product.uptime.uptime_30d !== null && (
                                                    <span className="font-normal opacity-80">· {product.uptime.uptime_30d}% uptime (30d)</span>
                                                )}
                                            </span>
                                        )}
                                        {product.last_verified_at && (
                                            <span className="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400">
                                                <Check className="h-3.5 w-3.5" aria-hidden="true" />
                                                Verified active{' '}
                                                {new Date(product.last_verified_at).toLocaleDateString('en-US', {
                                                    month: 'short',
                                                    year: 'numeric',
                                                    timeZone: 'UTC',
                                                })}
                                            </span>
                                        )}
                                    </div>
                                    {product.is_unique && (product.alternatives_to?.length ?? 0) === 0 && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-foreground/75">Alternative to:</span>
                                            <span
                                                className="rounded-full border border-violet-300 bg-violet-50 px-2.5 py-0.5 font-medium text-violet-700 dark:border-violet-700 dark:bg-violet-950 dark:text-violet-300"
                                                title="The maker says no established tool does what this product does."
                                            >
                                                ✦ Unique: no direct alternatives
                                            </span>
                                        </div>
                                    )}
                                    {(product.alternative_links?.length ?? 0) > 0 && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-foreground/75">Alternative to:</span>
                                            {(product.alternative_links ?? []).map((tool) => (
                                                <Link
                                                    key={tool.slug}
                                                    href={`/alternatives/${tool.slug}`}
                                                    className="rounded-full border border-border bg-surface px-2.5 py-0.5 font-medium text-foreground hover:border-primary hover:text-primary"
                                                >
                                                    {tool.name}
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                    {product.tool_page && (
                                        <Link href={`/alternatives/${product.tool_page}`} className="inline-block font-medium text-primary hover:underline">
                                            Best {product.name} alternatives
                                        </Link>
                                    )}
                                    {(product.indie_tags?.length ?? 0) > 0 && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-foreground/75">Indie Milestones:</span>
                                            {(product.indie_tags ?? []).map((tag) => (
                                                <span
                                                    key={tag}
                                                    className="rounded-full border border-primary/30 bg-primary-soft px-2.5 py-0.5 font-medium text-primary"
                                                >
                                                    {tag}
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                    {(product.tags.length > 0 || product.categories.length > 0) && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="inline-flex items-center gap-1 font-medium text-foreground/75">
                                                <Tag className="h-3.5 w-3.5" aria-hidden="true" />
                                                Launch Tags:
                                            </span>
                                            {product.categories.map((c) => (
                                                <Link
                                                    key={c.slug}
                                                    href={`/categories/${c.slug}`}
                                                    className="rounded-full bg-muted px-2.5 py-0.5 font-medium text-foreground/80 hover:text-primary"
                                                >
                                                    {c.name}
                                                </Link>
                                            ))}
                                            {product.tags.map((t) => (
                                                <Link
                                                    key={t.slug}
                                                    href={`/products?tag=${encodeURIComponent(t.slug)}`}
                                                    className="rounded-full bg-muted px-2.5 py-0.5 font-medium text-foreground/80 hover:text-primary"
                                                >
                                                    {t.name}
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                </div>

                                {/* Launch Team / Founders & Built With */}
                                <div className="space-y-3 rounded-xl border border-border bg-surface px-4 py-3.5">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex items-center gap-2.5 text-xs font-semibold text-foreground">
                                            <Users className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                                            <span>Founders &amp; Makers</span>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {(product.founders ?? []).map((founder) => (
                                                <span
                                                    key={founder}
                                                    className="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-xs font-medium text-foreground"
                                                >
                                                    <span className="flex h-4 w-4 items-center justify-center rounded-full bg-primary/15 text-[10px] font-bold text-primary">
                                                        {founder.charAt(0).toUpperCase()}
                                                    </span>
                                                    {founder}
                                                </span>
                                            ))}
                                            {product.owner ? (
                                                <Link
                                                    href={`/u/${product.owner.username}`}
                                                    className="inline-flex items-center gap-2 rounded-full bg-muted px-3 py-1 text-xs font-medium text-foreground hover:text-primary"
                                                >
                                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-primary text-[10px] font-bold text-primary-foreground">
                                                        {product.owner.name.charAt(0).toUpperCase()}
                                                    </span>
                                                    {product.owner.name}
                                                </Link>
                                            ) : (
                                                <Link
                                                    href={`/products/${product.slug}/claim`}
                                                    className="text-xs font-medium text-primary hover:underline"
                                                >
                                                    Claim this product
                                                </Link>
                                            )}
                                        </div>
                                    </div>

                                    {(product.tech_stack?.length ?? 0) > 0 && (
                                        <div className="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                                            <span className="text-xs font-semibold text-muted-foreground">Built with:</span>
                                            {(product.tech_stack ?? []).map((tech) => (
                                                <span
                                                    key={tech}
                                                    className="rounded-md border border-border bg-background px-2.5 py-0.5 text-xs font-medium text-foreground"
                                                >
                                                    {tech}
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                    {(product.status_badges?.length ?? 0) > 0 && (
                                        <div className="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                                            <span className="text-xs font-semibold text-muted-foreground">Status:</span>
                                            {(product.status_badges ?? []).map((bk) => {
                                                const def = FOUNDER_BADGE_MAP[bk];
                                                if (!def) return null;
                                                return (
                                                    <Link
                                                        key={bk}
                                                        href={`/products?badge=${encodeURIComponent(bk)}`}
                                                        className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium ${def.className}`}
                                                    >
                                                        {def.label}
                                                    </Link>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {/* Share on X + Founder Embeddable SVG Badge & Backlink Verifier */}
                                <div className="rounded-xl border border-border bg-surface p-4 space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <a
                                                href={`https://twitter.com/intent/tweet?text=${encodeURIComponent(
                                                    `Check out ${product.name}${product.tagline ? ` — ${product.tagline}` : ''} on NewMicroSaaS!`
                                                )}&url=${encodeURIComponent(seo.canonical)}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                                            >
                                                Share on X
                                            </a>
                                            {product.backlink_verified_at && (
                                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                                    <Check className="h-3.5 w-3.5" aria-hidden="true" />
                                                    Verified Member (dofollow active)
                                                </span>
                                            )}
                                        </div>
                                        {can_post_changelog && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => router.post(`/products/${product.slug}/verify-backlink`, {}, { preserveScroll: true })}
                                            >
                                                Verify Backlink
                                            </Button>
                                        )}
                                    </div>

                                    {can_post_changelog && product.badge_svg_url && (
                                        <div className="space-y-2 border-t border-border pt-3">
                                            <p className="text-xs font-semibold text-foreground">
                                                Embed &ldquo;Featured on NewMicroSaaS&rdquo; Badge (unlocks dofollow link):
                                            </p>
                                            <img loading="lazy" src={product.badge_svg_url} alt={`Featured badge for ${product.name}`} className="h-12 w-auto" />
                                            <code className="block overflow-x-auto rounded-md border border-border bg-background p-2 font-mono text-[11px] text-muted-foreground">
                                                {`<a href="${seo.canonical}" target="_blank" rel="noopener"><img src="${product.badge_svg_url}" alt="Featured on NewMicroSaaS" width="250" height="54" /></a>`}
                                            </code>
                                        </div>
                                    )}
                                </div>

                                {/* LINKED COMMUNITY FORUM DISCUSSION */}
                                {linked_forum_thread && <LinkedForumDiscussion thread={linked_forum_thread} />}

                                {/* COMMENT AREA (Threaded Discussion) */}
                                <ProductComments productSlug={product.slug} comments={comments} />

                                {/* Reviews Section directly below comments so all review tests & flows stay accessible */}
                                <section id="reviews" aria-labelledby="reviews-heading" className="border-t border-border pt-6">
                                    <h2 id="reviews-heading" className="mb-4 text-lg font-semibold tracking-tight">
                                        User Reviews
                                    </h2>
                                    <Reviews
                                        slug={product.slug}
                                        reviews={reviews}
                                        myReview={my_review}
                                        summary={review_summary}
                                        viewer={review_viewer}
                                    />
                                </section>
                            </div>
                        )}

                        {/* CHANGELOG / UPDATES TAB */}
                        {activeTab === 'changelog' && (
                            <ProductChangelogsPanel
                                productSlug={product.slug}
                                changelogs={changelogs}
                                canPost={can_post_changelog}
                            />
                        )}

                        {/* REVIEWS TAB */}
                        {activeTab === 'reviews' && (
                            <section aria-label="User Reviews">
                                <Reviews
                                    slug={product.slug}
                                    reviews={reviews}
                                    myReview={my_review}
                                    summary={review_summary}
                                    viewer={review_viewer}
                                />
                            </section>
                        )}

                        {/* FEATURES TAB */}
                        {activeTab === 'features' && (
                            <section aria-label="Key Features" className="space-y-3">
                                {product.features.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-border px-4 py-6 text-sm text-muted-foreground">
                                        No features listed yet.
                                    </p>
                                ) : (
                                    product.features.map((f) => (
                                        <div key={f.id} className="rounded-xl border border-border bg-surface p-4">
                                            <p className="text-sm font-semibold text-foreground">{f.title}</p>
                                            {f.description && (
                                                <p className="mt-1 text-sm text-muted-foreground">{f.description}</p>
                                            )}
                                        </div>
                                    ))
                                )}
                            </section>
                        )}

                        {/* PRICING TAB */}
                        {activeTab === 'pricing' && (
                            <section aria-label="Pricing" className="rounded-xl border border-border bg-surface p-5">
                                <p className="text-sm font-medium text-foreground">
                                    Pricing model: <span className="font-semibold text-primary">{pricing}</span>
                                </p>
                                <p className="mt-1.5 text-sm text-muted-foreground">
                                    Visit the official website for the latest plans, tiers, and enterprise options.
                                </p>
                            </section>
                        )}
                    </div>

                    {/* RIGHT SIDEBAR */}
                    <aside aria-label="Product sidebar" className="space-y-6">
                        {/* Rank & Actions Card */}
                        <div className="rounded-xl border border-border bg-surface p-5">
                            <p className="text-xs font-semibold text-muted-foreground">Directory Rank</p>
                            <div className="mt-1 flex items-baseline justify-between">
                                <span className="text-3xl font-bold tracking-tight text-foreground">
                                    #{product.rank ?? 1}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {product.votes_count} {product.votes_count === 1 ? 'point' : 'points'}
                                </span>
                            </div>

                            <div className="mt-4 border-t border-border pt-4">
                                <ul className="space-y-2.5 text-[13px] font-medium text-muted-foreground">
                                    <li>
                                        <Link
                                            href="/collections"
                                            className="inline-flex items-center gap-2.5 transition-colors hover:text-foreground"
                                        >
                                            <FolderPlus className="h-4 w-4" aria-hidden="true" />
                                            Add to collection
                                        </Link>
                                    </li>
                                    <li>
                                        <button
                                            type="button"
                                            onClick={handleShare}
                                            className="inline-flex items-center gap-2.5 transition-colors hover:text-foreground"
                                        >
                                            {copied ? (
                                                <>
                                                    <Check className="h-4 w-4 text-success" aria-hidden="true" />
                                                    Link copied!
                                                </>
                                            ) : (
                                                <>
                                                    <Share2 className="h-4 w-4" aria-hidden="true" />
                                                    Share
                                                </>
                                            )}
                                        </button>
                                    </li>
                                    <li>
                                        <Link
                                            href="/owner/analytics"
                                            className="inline-flex items-center gap-2.5 transition-colors hover:text-foreground"
                                        >
                                            <BarChart3 className="h-4 w-4" aria-hidden="true" />
                                            Analytics
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        {/* Company Info */}
                        <div className="space-y-3 border-t border-border pt-5 text-[13px]">
                            <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                Company Info
                            </h2>
                            <ul className="space-y-2 text-muted-foreground">
                                {product.website_url && (
                                    <li>
                                        <a
                                            href={`/go/${encodeURIComponent(product.slug)}`}
                                            target="_blank"
                                            rel="noopener noreferrer nofollow"
                                            className="inline-flex items-center gap-2 font-medium text-foreground hover:text-primary"
                                        >
                                            <Globe className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                                            {hostname(product.website_url)}
                                        </a>
                                    </li>
                                )}
                                {year && (
                                    <li className="inline-flex items-center gap-2">
                                        <Calendar className="h-4 w-4" aria-hidden="true" />
                                        Launched in {year}
                                    </li>
                                )}
                                <li className="flex items-center justify-between text-xs">
                                    <span>Pricing</span>
                                    <span className="font-medium text-foreground">{pricing}</span>
                                </li>
                                <li className="flex items-center justify-between text-xs">
                                    <span>Type</span>
                                    <span className="font-medium text-foreground">{label(product.product_type)}</span>
                                </li>
                            </ul>

                            {social.length > 0 && (
                                <div className="flex flex-wrap gap-2 pt-1">
                                    {social.map((l) => (
                                        <a
                                            key={l.id}
                                            href={l.url}
                                            target="_blank"
                                            rel="noopener noreferrer nofollow"
                                            className="rounded-md border border-border bg-surface px-2.5 py-1 text-xs font-medium text-foreground hover:border-primary/50 hover:text-primary"
                                        >
                                            {l.label}
                                        </a>
                                    ))}
                                </div>
                            )}

                            {/* Forum link */}
                            <div className="pt-2">
                                <p className="mb-1.5 text-xs font-semibold text-foreground">Forum</p>
                                <Link
                                    href={`/forum?q=${encodeURIComponent(product.name)}`}
                                    className="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-primary"
                                >
                                    <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                    t/{product.slug}
                                </Link>
                            </div>
                        </div>

                        {/* Similar Products (Compact Product Hunt style vertical list) */}
                        {similar.length > 0 && (
                            <div className="space-y-4 border-t border-border pt-5">
                                <h2 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Similar Products
                                </h2>
                                <ul className="space-y-4">
                                    {similar.slice(0, 5).map((item) => (
                                        <li key={item.id} className="flex items-start gap-3">
                                            <Link href={`/products/${item.slug}`} className="shrink-0">
                                                {item.logo_url ? (
                                                    <img
                                                        src={item.logo_url}
                                                        alt={item.name}
                                                        className="h-10 w-10 rounded-lg border border-border object-cover"
                                                        loading="lazy"
                                                    />
                                                ) : (
                                                    <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#18181B] text-xs font-bold text-white">
                                                        {item.name.slice(0, 2).toUpperCase()}
                                                    </div>
                                                )}
                                            </Link>
                                            <div className="min-w-0 flex-1">
                                                <Link
                                                    href={`/products/${item.slug}`}
                                                    className="block truncate text-[13.5px] font-semibold text-foreground hover:text-primary"
                                                >
                                                    {item.name}
                                                </Link>
                                                {item.tagline && (
                                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                                        {item.tagline}
                                                    </p>
                                                )}
                                                <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                                    {item.rating_avg !== null && (
                                                        <span className="inline-flex items-center gap-0.5 font-medium text-foreground/80">
                                                            <Star className="h-3 w-3 fill-amber-400 text-amber-400" />
                                                            {item.rating_avg.toFixed(1)} ({item.reviews_count})
                                                        </span>
                                                    )}
                                                    {item.category && (
                                                        <span className="rounded bg-muted px-1.5 py-0.5 text-[10.5px] font-medium text-foreground/75">
                                                            {item.category.name}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                <Link
                                    href={`/products/${product.slug}/alternatives`}
                                    className="inline-block text-xs font-semibold text-primary hover:underline"
                                >
                                    View more &rarr;
                                </Link>
                            </div>
                        )}
                    </aside>
                </div>

                <RecentlyViewed excludeSlug={product.slug} className="mt-10 border-t border-border pt-6" />
            </div>
        </PublicLayout>
    );
}
