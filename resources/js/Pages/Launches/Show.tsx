import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';
import { Calendar, ChevronUp, ExternalLink, MessageSquare } from 'lucide-react';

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
        comments_count: number;
        can_edit: boolean;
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
    timezone: string;
}

const STATUS_LABELS: Record<string, string> = {
    draft: 'Draft',
    pending_approval: 'Pending approval',
    scheduled: 'Scheduled',
    live: 'Live',
    ended: 'Ended',
};

export default function Show({ launch, product, timezone }: Props) {
    return (
        <PublicLayout>
            <Head title={`${product.name} Launch (${launch.launch_date})`} />
            <div className="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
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
                        <div className="flex shrink-0 items-center gap-2">
                            <div
                                className="flex flex-col items-center justify-center rounded-md border border-border bg-surface px-4 py-2 text-sm font-semibold"
                                aria-label={`Launch votes: ${launch.votes_count}`}
                            >
                                <ChevronUp className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                                <span>{launch.votes_count}</span>
                            </div>
                        </div>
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
                    <h2 id="launch-discussion" className="mb-3 flex items-center gap-2 text-lg font-semibold">
                        <MessageSquare className="h-5 w-5" aria-hidden="true" />
                        Launch discussion ({launch.comments_count})
                    </h2>
                    <p className="rounded-md border border-dashed border-border px-4 py-6 text-sm text-muted-foreground">
                        No comments yet.
                    </p>
                </section>
            </div>
        </PublicLayout>
    );
}
