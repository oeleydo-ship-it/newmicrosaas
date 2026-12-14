import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Calendar, Rocket } from 'lucide-react';

interface OwnerLaunch {
    id: number;
    slug: string;
    status: string;
    tagline: string;
    launch_date: string;
    votes_count: number;
    can_edit: boolean;
    product: { id: number; name: string; slug: string; logo_url: string | null };
}

interface Props {
    launches: { data: OwnerLaunch[]; links: PaginationLink[]; total: number };
    owned_published_count: number;
    timezone: string;
}

const STATUS_LABELS: Record<string, string> = {
    draft: 'Draft',
    pending_approval: 'Pending approval',
    scheduled: 'Scheduled',
    live: 'Live',
    ended: 'Ended',
};

export default function Index({ launches, owned_published_count, timezone }: Props) {
    const cancel = (id: number) => {
        router.delete(`/owner/launches/${id}`, { preserveScroll: true });
    };

    return (
        <DashboardLayout>
            <Head title="My Launches" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">My launches</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Schedule and manage launch days for your published products ({timezone}).
                    </p>
                </div>
                {owned_published_count > 0 && (
                    <Button asChild>
                        <Link href="/owner/launches/create">Schedule a launch</Link>
                    </Button>
                )}
            </div>

            {launches.data.length === 0 ? (
                <EmptyState
                    icon={<Rocket className="h-6 w-6" aria-hidden="true" />}
                    title="No launches scheduled yet"
                    description={
                        owned_published_count > 0
                            ? 'Pick a launch date for one of your published products.'
                            : 'You need a published product you own before scheduling a launch.'
                    }
                    action={
                        owned_published_count > 0 ? (
                            <Button asChild>
                                <Link href="/owner/launches/create">Schedule a launch</Link>
                            </Button>
                        ) : (
                            <Button asChild variant="secondary">
                                <Link href="/submit">Submit a product</Link>
                            </Button>
                        )
                    }
                />
            ) : (
                <ul className="space-y-3">
                    {launches.data.map((l) => (
                        <li
                            key={l.id}
                            className="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-border bg-surface p-4"
                        >
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={`/launches/${l.slug}`} className="font-semibold hover:underline">
                                        {l.product.name}
                                    </Link>
                                    <Badge variant={l.status === 'live' ? 'primary' : 'default'}>
                                        {STATUS_LABELS[l.status] ?? l.status}
                                    </Badge>
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">{l.tagline}</p>
                                <p className="mt-1 inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                                    <Calendar className="h-3.5 w-3.5" aria-hidden="true" />
                                    {l.launch_date} · {l.votes_count} launch votes
                                </p>
                            </div>
                            <div className="flex shrink-0 gap-2">
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={`/launches/${l.slug}`}>View</Link>
                                </Button>
                                {l.can_edit && (
                                    <>
                                        <Button asChild size="sm" variant="secondary">
                                            <Link href={`/owner/launches/${l.id}/edit`}>Edit</Link>
                                        </Button>
                                        <Button size="sm" variant="ghost" onClick={() => cancel(l.id)}>
                                            Cancel
                                        </Button>
                                    </>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <Pagination links={launches.links} className="mt-6" />
        </DashboardLayout>
    );
}
