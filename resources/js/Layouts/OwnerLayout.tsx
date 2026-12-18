import { SidebarShell } from '@/Components/layout/SidebarShell';
import { Activity, BadgeDollarSign, BarChart3, Code2, CreditCard, LayoutDashboard, Megaphone, MessageSquareQuote, Package, Rocket, SearchCheck, Settings, Star, Users } from 'lucide-react';
import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

const icon = 'h-4 w-4';

export default function OwnerLayout({ children }: PropsWithChildren) {
    return (
        <PublicLayout>
            <SidebarShell
                title="Owner Portal"
                items={[
                    { label: 'Overview', href: '/owner', icon: <LayoutDashboard className={icon} aria-hidden="true" /> },
                    { label: 'Products', href: '/owner/products', icon: <Package className={icon} aria-hidden="true" /> },
                    { label: 'Analytics', href: '/owner/analytics', icon: <BarChart3 className={icon} aria-hidden="true" /> },
                    { label: 'Reviews', href: '/owner/reviews', icon: <Star className={icon} aria-hidden="true" /> },
                    { label: 'Launches', href: '/owner/launches', icon: <Rocket className={icon} aria-hidden="true" /> },
                    { label: 'Updates', href: '/owner/updates', icon: <Megaphone className={icon} aria-hidden="true" /> },
                    { label: 'Uptime', href: '/owner/uptime', icon: <Activity className={icon} aria-hidden="true" /> },
                    { label: 'Social proof', href: '/owner/social-proof', icon: <MessageSquareQuote className={icon} aria-hidden="true" /> },
                    { label: 'SEO audits', href: '/owner/seo', icon: <SearchCheck className={icon} aria-hidden="true" /> },
                    { label: 'Badges & cards', href: '/owner/widgets', icon: <Code2 className={icon} aria-hidden="true" /> },
                    { label: 'Team', href: '/owner/team', icon: <Users className={icon} aria-hidden="true" /> },
                    { label: 'Billing & plans', href: '/dashboard/billing', icon: <CreditCard className={icon} aria-hidden="true" /> },
                    { label: 'Sponsor a product', href: '/owner/billing', icon: <BadgeDollarSign className={icon} aria-hidden="true" /> },
                    { label: 'Settings', href: '/owner/settings', icon: <Settings className={icon} aria-hidden="true" /> },
                ]}
            >
                {children}
            </SidebarShell>
        </PublicLayout>
    );
}
