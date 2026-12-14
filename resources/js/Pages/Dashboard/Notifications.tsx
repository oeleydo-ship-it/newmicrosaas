import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { formatDate } from '@/lib/format';
import { Head, Link, router } from '@inertiajs/react';
import { Bell } from 'lucide-react';

export interface NotificationItem {
    id: string;
    message: string;
    url: string | null;
    read: boolean;
    created_at: string | null;
}

interface Props {
    notifications: { data: NotificationItem[]; links: PaginationLink[]; total: number };
    unread: number;
}

export default function Notifications({ notifications, unread }: Props) {
    const markRead = (id: string) => router.post(`/dashboard/notifications/${id}/read`, {}, { preserveScroll: true });

    return (
        <DashboardLayout>
            <Head title="Notifications" />
            <AdminFlash />
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">Notifications</h1>
                <div className="flex gap-2">
                    <Button asChild variant="secondary">
                        <Link href="/dashboard/settings#notifications">Email preferences</Link>
                    </Button>
                    {unread > 0 && (
                        <Button onClick={() => router.post('/dashboard/notifications/read', {}, { preserveScroll: true })}>Mark all as read ({unread})</Button>
                    )}
                </div>
            </div>

            {notifications.data.length === 0 ? (
                <EmptyState
                    icon={<Bell className="h-6 w-6" aria-hidden="true" />}
                    title="No notifications yet"
                    description="You will see new reviews on your products, owner responses to your reviews and moderation decisions here."
                />
            ) : (
                <ul className="space-y-2">
                    {notifications.data.map((n) => (
                        <li key={n.id} className="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-surface px-4 py-3">
                            {!n.read && <span className="h-2 w-2 shrink-0 rounded-full bg-primary" role="img" aria-label="Unread" />}
                            <div className="min-w-0 flex-1">
                                <p className={n.read ? 'text-sm text-muted-foreground' : 'text-sm font-medium'}>{n.message}</p>
                                <p className="text-xs text-muted-foreground">{formatDate(n.created_at)}</p>
                            </div>
                            {n.url && (
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={n.url}>View</Link>
                                </Button>
                            )}
                            {!n.read && (
                                <Button size="sm" variant="ghost" onClick={() => markRead(n.id)}>
                                    Mark as read
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Pagination links={notifications.links} className="mt-6" />
        </DashboardLayout>
    );
}
