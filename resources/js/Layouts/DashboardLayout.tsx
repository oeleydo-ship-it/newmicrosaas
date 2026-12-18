import { SidebarShell } from '@/Components/layout/SidebarShell';
import { PageProps } from '@/types';
import { usePage } from '@inertiajs/react';
import { Activity, BadgeDollarSign, Bell, Bookmark, CreditCard, Inbox, LayoutDashboard, Megaphone, Rocket, SearchCheck, Settings, Shield, Star, UserRound } from 'lucide-react';
import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

const icon = 'h-4 w-4';

/** One navigation for the whole signed-in area: overview, submissions, reviews, bookmarks, notifications, settings. */
export default function DashboardLayout({ children }: PropsWithChildren) {
    const { auth } = usePage<PageProps>().props;

    return (
        <PublicLayout>
            <SidebarShell
                title="Dashboard"
                items={[
                    ...(auth?.is_admin ? [{ label: 'Admin Panel', href: '/admin', icon: <Shield className={icon} aria-hidden="true" /> }] : []),
                    { label: 'Overview', href: '/dashboard', icon: <LayoutDashboard className={icon} aria-hidden="true" /> },
                    { label: 'My submissions', href: '/dashboard/submissions', icon: <Inbox className={icon} aria-hidden="true" /> },
                    { label: 'My launches', href: '/owner/launches', icon: <Rocket className={icon} aria-hidden="true" /> },
                    { label: 'Reviews', href: '/dashboard/reviews', icon: <Star className={icon} aria-hidden="true" /> },
                    { label: 'Bookmarks', href: '/dashboard/bookmarks', icon: <Bookmark className={icon} aria-hidden="true" /> },
                    { label: 'Social proof', href: '/owner/social-proof', icon: <Megaphone className={icon} aria-hidden="true" /> },
                    { label: 'Uptime monitor', href: '/owner/uptime', icon: <Activity className={icon} aria-hidden="true" /> },
                    { label: 'SEO audits', href: '/owner/seo', icon: <SearchCheck className={icon} aria-hidden="true" /> },
                    { label: 'Billing & plans', href: '/dashboard/billing', icon: <CreditCard className={icon} aria-hidden="true" /> },
                    { label: 'Sponsor a product', href: '/owner/billing', icon: <BadgeDollarSign className={icon} aria-hidden="true" /> },
                    { label: 'Notifications', href: '/dashboard/notifications', icon: <Bell className={icon} aria-hidden="true" />, badge: auth?.unread_notifications ?? 0 },
                    { label: 'Settings', href: '/dashboard/settings', icon: <Settings className={icon} aria-hidden="true" />, also: ['/profile'] },
                    ...(auth?.username ? [{ label: 'Public profile', href: `/u/${auth.username}`, icon: <UserRound className={icon} aria-hidden="true" /> }] : []),
                ]}
            >
                {children}
            </SidebarShell>
        </PublicLayout>
    );
}
