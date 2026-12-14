import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { formatDate } from '@/lib/format';
import { Head, Link, usePage } from '@inertiajs/react';
import { Bell, Bookmark, Inbox, Star, ThumbsUp } from 'lucide-react';
import { ReactNode } from 'react';
import type { NotificationItem } from './Notifications';

interface Props {
    stats: { reviews: number; bookmarks: number; votes: number; submissions: number; owned_products: number; unread_notifications: number };
    recent_notifications: NotificationItem[];
    profile_url: string;
}

function Stat({ href, icon, label, value }: { href?: string; icon: ReactNode; label: string; value: number }) {
    const body = (
        <Card className="flex items-center gap-3 p-4 transition-shadow hover:shadow-md">
            <span className="flex h-10 w-10 items-center justify-center rounded-md bg-primary-soft text-primary" aria-hidden="true">
                {icon}
            </span>
            <span>
                <span className="block text-2xl font-semibold leading-none">{value}</span>
                <span className="text-sm text-muted-foreground">{label}</span>
            </span>
        </Card>
    );
    return href ? <Link href={href}>{body}</Link> : body;
}

export default function Overview({ stats, recent_notifications, profile_url }: Props) {
    const { auth } = usePage().props as unknown as { auth: { user: { name: string } } };

    return (
        <DashboardLayout>
            <Head title="Dashboard" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Welcome back, {auth.user.name}</h1>
                <div className="flex gap-2">
                    <Button asChild variant="secondary">
                        <Link href={profile_url}>View public profile</Link>
                    </Button>
                    <Button asChild>
                        <Link href="/submit">Submit a product</Link>
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Stat href="/dashboard/submissions" icon={<Inbox className="h-5 w-5" />} label="Submissions" value={stats.submissions} />
                <Stat href="/dashboard/reviews" icon={<Star className="h-5 w-5" />} label="Reviews written" value={stats.reviews} />
                <Stat href="/dashboard/bookmarks" icon={<Bookmark className="h-5 w-5" />} label="Bookmarks" value={stats.bookmarks} />
                <Stat icon={<ThumbsUp className="h-5 w-5" />} label="Products upvoted" value={stats.votes} />
                <Stat href="/dashboard/notifications" icon={<Bell className="h-5 w-5" />} label="Unread notifications" value={stats.unread_notifications} />
                {stats.owned_products > 0 && <Stat href="/dashboard/reviews" icon={<Star className="h-5 w-5" />} label="Products you own" value={stats.owned_products} />}
            </div>

            <section aria-labelledby="recent" className="mt-8">
                <div className="mb-3 flex items-center justify-between">
                    <h2 id="recent" className="text-lg font-semibold">
                        Recent notifications
                    </h2>
                    <Link href="/dashboard/notifications" className="text-sm font-medium text-primary hover:underline">
                        See all
                    </Link>
                </div>
                {recent_notifications.length === 0 ? (
                    <p className="rounded-md border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">Nothing yet. You will be notified about reviews, responses and moderation decisions.</p>
                ) : (
                    <ul className="divide-y divide-border rounded-lg border border-border">
                        {recent_notifications.map((n) => (
                            <li key={n.id} className="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <span className={n.read ? 'text-muted-foreground' : 'font-medium'}>{n.url ? <Link href={n.url} className="hover:underline">{n.message}</Link> : n.message}</span>
                                <span className="shrink-0 text-xs text-muted-foreground">{formatDate(n.created_at)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </DashboardLayout>
    );
}
