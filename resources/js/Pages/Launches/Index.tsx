import { LaunchUpvoteButton } from '@/Components/domain/LaunchUpvoteButton';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import PublicLayout from '@/Layouts/PublicLayout';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { Award, Calendar, MessageSquare, Rocket } from 'lucide-react';

interface LaunchCard {
    id: number;
    slug: string;
    status: string;
    tagline: string;
    launch_date: string;
    scheduled_at?: string | null;
    ends_at?: string | null;
    votes_count: number;
    viewer_voted?: boolean;
    comments_count: number;
    ranking?: { rank: number; votes: number; badge: string | null; badge_url: string | null } | null;
    product: {
        id: number;
        name: string;
        slug: string;
        logo_url: string | null;
        pricing_model: string | null;
        categories: { name: string; slug: string }[];
    };
}

interface Props {
    view: 'live' | 'upcoming' | 'past';
    timezone: string;
    today: string;
    counts: { live: number; upcoming: number; past: number };
    launches: { data: LaunchCard[]; links: PaginationLink[]; total: number };
}

const TABS: { key: Props['view']; label: string }[] = [
    { key: 'live', label: 'Live today' },
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'past', label: 'Past launches' },
];

function formatCountdown(iso?: string | null): string | null {
    if (!iso) return null;
    const diffMs = new Date(iso).getTime() - Date.now();
    if (diffMs <= 0) return 'Launching now';
    const totalHours = Math.floor(diffMs / 3_600_000);
    const days = Math.floor(totalHours / 24);
    const hours = totalHours % 24;
    if (days > 0) return `Auto-launches in ${days}d ${hours}h`;
    const mins = Math.max(1, Math.floor((diffMs % 3_600_000) / 60_000));
    return hours > 0 ? `Auto-launches in ${hours}h ${mins}m` : `Auto-launches in ${mins}m`;
}

export default function Index({ view, timezone, today, counts, launches }: Props) {
    return (
        <PublicLayout>
            <Head title="Product Launches" />
            <div className="mx-auto w-full max-w-[1440px] px-4 py-10 sm:px-6 lg:px-8 xl:px-10">
                <header className="mb-8 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">Launches</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Daily AI SaaS launches · {today} ({timezone})
                        </p>
                    </div>
                    <Button asChild>
                        <Link href="/owner/launches/create">Schedule a launch</Link>
                    </Button>
                </header>

                <nav aria-label="Launch views" className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3">
                    {TABS.map((tab) => {
                        const active = view === tab.key;
                        return (
                            <Link
                                key={tab.key}
                                href={`/launches?view=${tab.key}`}
                                className={cn(
                                    'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                    active
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                                aria-current={active ? 'page' : undefined}
                            >
                                {tab.label}
                                <span
                                    className={cn(
                                        'rounded-full px-1.5 py-0.5 text-xs',
                                        active ? 'bg-primary-foreground/20' : 'bg-muted',
                                    )}
                                >
                                    {counts[tab.key]}
                                </span>
                            </Link>
                        );
                    })}
                </nav>

                {/* Keeps the outline h1 > h2 > h3 for the launch cards below. */}
                <h2 className="sr-only">{TABS.find((t) => t.key === view)?.label ?? 'Launches'}</h2>

                {launches.data.length === 0 ? (
                    <EmptyState
                        icon={<Rocket className="h-6 w-6" aria-hidden="true" />}
                        title={
                            view === 'live'
                                ? 'No launches live right now'
                                : view === 'upcoming'
                                  ? 'No upcoming launches scheduled'
                                  : 'No past launches yet'
                        }
                        description="Verified product owners can schedule a launch day for any published product."
                        action={
                            <Button asChild>
                                <Link href="/owner/launches/create">Schedule a launch</Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="space-y-3">
                        {launches.data.map((launch, index) => (
                            <li key={launch.id}>
                                <Card className="flex items-center gap-4 p-4 transition-shadow hover:shadow-md">
                                    <span className="w-6 shrink-0 text-center text-sm font-semibold text-muted-foreground">
                                        {launch.ranking ? `#${launch.ranking.rank}` : index + 1}
                                    </span>
                                    {launch.product.logo_url ? (
                                        <img loading="lazy"
                                            src={launch.product.logo_url}
                                            alt=""
                                            className="h-12 w-12 shrink-0 rounded-lg object-cover"
                                        />
                                    ) : (
                                        <div
                                            aria-hidden="true"
                                            className="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-lg font-semibold text-primary"
                                        >
                                            {launch.product.name.charAt(0).toUpperCase()}
                                        </div>
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={`/launches/${launch.slug}`}
                                                className="font-semibold text-foreground hover:underline"
                                            >
                                                {launch.product.name}
                                            </Link>
                                            {launch.status === 'live' && <Badge variant="primary">Live</Badge>}
                                            {launch.status === 'scheduled' && (
                                                <Badge variant="default">
                                                    <Calendar className="mr-1 h-3 w-3" aria-hidden="true" />
                                                    <span suppressHydrationWarning>{formatCountdown(launch.scheduled_at) ?? launch.launch_date}</span>
                                                </Badge>
                                            )}
                                            {launch.ranking?.badge && (
                                                <Badge variant="primary">
                                                    <Award className="mr-1 h-3 w-3" aria-hidden="true" />
                                                    {launch.ranking.badge === 'product_of_the_day'
                                                        ? '#1 Product of the Day'
                                                        : `#${launch.ranking.rank} Top 5`}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-0.5 truncate text-sm text-muted-foreground">{launch.tagline}</p>
                                        <div className="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            {launch.product.categories.slice(0, 3).map((c) => (
                                                <span key={c.slug} className="rounded bg-muted px-1.5 py-0.5">
                                                    {c.name}
                                                </span>
                                            ))}
                                            <span className="inline-flex items-center gap-1">
                                                <MessageSquare className="h-3.5 w-3.5" aria-hidden="true" />
                                                {launch.comments_count}
                                            </span>
                                        </div>
                                    </div>
                                    <LaunchUpvoteButton
                                        slug={launch.slug}
                                        count={launch.ranking ? launch.ranking.votes : launch.votes_count}
                                        voted={launch.viewer_voted}
                                        disabled={launch.status !== 'live'}
                                    />
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination links={launches.links} className="mt-6" />
            </div>
        </PublicLayout>
    );
}
