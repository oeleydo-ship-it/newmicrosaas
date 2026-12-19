import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { formatDate } from '@/lib/format';
import { Stars } from '@/Pages/Products/partials/Reviews';
import { Head, Link } from '@inertiajs/react';
import { BadgeCheck, Calendar, ExternalLink, Lock, Mail, Star } from 'lucide-react';

interface ProfileData {
    username: string;
    name: string;
    initial: string;
    joined_at: string | null;
    is_verified?: boolean;
    is_private: boolean;
    is_self: boolean;
    details_visible: boolean;
    bio: string | null;
    website: string | null;
    email: string | null;
    reviews_count: number;
    threads_count?: number;
    replies_count?: number;
}

interface FounderProduct {
    name: string;
    href: string;
    tagline: string | null;
    logo_url: string | null;
}

interface ProfileReview {
    id: number;
    rating: number;
    title: string | null;
    body: string;
    created_at: string | null;
    product: { name: string; slug: string; logo_url: string | null };
}

interface Props {
    profile: ProfileData;
    reviews: { data: ProfileReview[]; links: PaginationLink[]; total: number } | null;
    products?: FounderProduct[];
    seo: { canonical: string; noindex: boolean };
}

function hostname(url: string): string {
    try {
        return new URL(url).hostname;
    } catch {
        return url;
    }
}

export default function Show({ profile, reviews, products = [], seo }: Props) {
    return (
        <PublicLayout>
            <Head title={`${profile.name} (@${profile.username})`}>
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
                {seo.noindex && <meta head-key="robots" name="robots" content="noindex, follow" />}
            </Head>

            <div className="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
                <Card className="p-6">
                    <header className="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <div
                            aria-hidden="true"
                            className="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-primary-soft text-2xl font-semibold text-primary"
                        >
                            {profile.initial}
                        </div>
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold tracking-tight">{profile.name}</h1>
                                {profile.is_verified && (
                                    <span
                                        title="Verified member"
                                        className="inline-flex items-center gap-1 rounded-full bg-blue-500/10 px-2.5 py-0.5 text-xs font-semibold text-blue-600 dark:text-blue-400"
                                    >
                                        <BadgeCheck className="h-3.5 w-3.5" aria-hidden="true" />
                                        Verified
                                    </span>
                                )}
                                {profile.is_private && (
                                    <Badge variant="default">
                                        <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                                        Private
                                    </Badge>
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">@{profile.username}</p>

                            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
                                {profile.joined_at && (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Calendar className="h-4 w-4" aria-hidden="true" />
                                        Joined {formatDate(profile.joined_at)}
                                    </span>
                                )}
                                {profile.details_visible && profile.website && (
                                    <a
                                        href={profile.website}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1 text-primary hover:underline"
                                    >
                                        <ExternalLink className="h-4 w-4" aria-hidden="true" />
                                        {hostname(profile.website)}
                                    </a>
                                )}
                                {profile.email && (
                                    <span className="inline-flex items-center gap-1.5">
                                        <Mail className="h-4 w-4" aria-hidden="true" />
                                        {profile.email}
                                    </span>
                                )}
                            </div>

                            {profile.details_visible && profile.bio && (
                                <p className="mt-4 whitespace-pre-line text-sm text-foreground">{profile.bio}</p>
                            )}
                        </div>
                        {profile.is_self && (
                            <Button asChild variant="secondary" size="sm">
                                <Link href="/dashboard/settings">Edit profile</Link>
                            </Button>
                        )}
                    </header>
                </Card>

                {products.length > 0 && (
                    <section aria-labelledby="profile-products" className="mt-8">
                        <h2 id="profile-products" className="mb-4 text-xl font-semibold tracking-tight">
                            Products by {profile.name} ({products.length})
                        </h2>
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {products.map((p) => (
                                <li key={p.href}>
                                    <Link
                                        href={p.href}
                                        className="flex items-center gap-3 rounded-xl border border-border bg-surface p-3 transition hover:border-primary/40"
                                    >
                                        {p.logo_url ? (
                                            <img src={p.logo_url} alt={`${p.name} logo`} loading="lazy" className="h-10 w-10 shrink-0 rounded-lg border border-border object-cover" />
                                        ) : (
                                            <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 font-bold text-primary" aria-hidden="true">
                                                {p.name.slice(0, 1)}
                                            </span>
                                        )}
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium">{p.name}</span>
                                            {p.tagline && <span className="block truncate text-sm text-muted-foreground">{p.tagline}</span>}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {!profile.details_visible ? (
                    <div className="mt-8">
                        <EmptyState
                            icon={<Lock className="h-6 w-6" aria-hidden="true" />}
                            title="This profile is private"
                            description="This member has chosen to keep their bio, website and reviews private."
                        />
                    </div>
                ) : (
                    <section aria-labelledby="profile-reviews" className="mt-8">
                        <div className="mb-4 flex items-center justify-between">
                            <h2 id="profile-reviews" className="text-xl font-semibold tracking-tight">
                                Reviews ({profile.reviews_count})
                            </h2>
                        </div>

                        {!reviews || reviews.data.length === 0 ? (
                            <EmptyState
                                icon={<Star className="h-6 w-6" aria-hidden="true" />}
                                title="No reviews yet"
                                description={
                                    profile.is_self
                                        ? 'Reviews you write on published products will appear here.'
                                        : 'This member has not reviewed any published products yet.'
                                }
                            />
                        ) : (
                            <>
                                <ul className="space-y-3">
                                    {reviews.data.map((r) => (
                                        <li key={r.id} className="rounded-lg border border-border bg-surface p-4">
                                            <div className="flex items-start gap-3">
                                                {r.product.logo_url ? (
                                                    <img loading="lazy"
                                                        src={r.product.logo_url}
                                                        alt=""
                                                        className="h-10 w-10 shrink-0 rounded-md object-cover"
                                                    />
                                                ) : (
                                                    <div
                                                        aria-hidden="true"
                                                        className="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-primary-soft text-sm font-semibold text-primary"
                                                    >
                                                        {r.product.name.charAt(0).toUpperCase()}
                                                    </div>
                                                )}
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                        <Link
                                                            href={`/products/${r.product.slug}#reviews`}
                                                            className="font-medium hover:underline"
                                                        >
                                                            {r.product.name}
                                                        </Link>
                                                        <Stars value={r.rating} />
                                                        <span className="text-xs text-muted-foreground">
                                                            {formatDate(r.created_at)}
                                                        </span>
                                                    </div>
                                                    {r.title && <p className="mt-1 font-semibold">{r.title}</p>}
                                                    <p className="mt-1 whitespace-pre-line text-sm">{r.body}</p>
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                                <Pagination links={reviews.links} className="mt-6" />
                            </>
                        )}
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
