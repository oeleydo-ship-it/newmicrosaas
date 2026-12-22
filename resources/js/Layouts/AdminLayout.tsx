import { AdminFlash } from '@/Components/admin/AdminFlash';
import { SidebarShell } from '@/Components/layout/SidebarShell';
import { usePage } from '@inertiajs/react';
import {
    BadgeDollarSign,
    BarChart3,
    CreditCard,
    Megaphone,
    BookOpen,
    FileCode2,
    FileText,
    FolderTree,
    Inbox,
    LayoutDashboard,
    PanelBottom,
    MessageSquare,
    MessageSquareWarning,
    Package,
    Rocket,
    SearchCheck,
    Settings,
    ShieldCheck,
    Tags,
    Users,
    Handshake,
} from 'lucide-react';
import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

const icon = 'h-4 w-4';

export default function AdminLayout({ children }: PropsWithChildren) {
    const { auth } = usePage().props as unknown as { auth: { is_admin?: boolean; is_super_admin?: boolean } };
    const isAdmin = !!auth?.is_admin;
    const isSuperAdmin = !!auth?.is_super_admin;

    // Moderators only get the pages they can use; admin-only links are hidden (the server still enforces it).
    const items = [
        ...(isAdmin ? [{ label: 'Overview', href: '/admin', icon: <LayoutDashboard className={icon} aria-hidden="true" /> }] : []),
        { label: 'Products', href: '/admin/products', icon: <Package className={icon} aria-hidden="true" /> },
        { label: 'Submissions', href: '/admin/submissions', icon: <Inbox className={icon} aria-hidden="true" /> },
        { label: 'Reviews', href: '/admin/reviews', icon: <MessageSquareWarning className={icon} aria-hidden="true" /> },
        { label: 'Launches', href: '/admin/launches', icon: <Rocket className={icon} aria-hidden="true" /> },
        ...(isAdmin
            ? [
                  { label: 'Categories', href: '/admin/categories', icon: <FolderTree className={icon} aria-hidden="true" /> },
                  { label: 'Tags', href: '/admin/tags', icon: <Tags className={icon} aria-hidden="true" /> },
                  { label: 'Pages', href: '/admin/pages', icon: <FileCode2 className={icon} aria-hidden="true" /> },
                  { label: 'Footer', href: '/admin/footer', icon: <PanelBottom className={icon} aria-hidden="true" /> },
                  { label: 'Blog & SEO', href: '/admin/blog', icon: <BookOpen className={icon} aria-hidden="true" /> },
                  { label: 'Forum', href: '/admin/forum', icon: <MessageSquare className={icon} aria-hidden="true" /> },
                  { label: 'Users', href: '/admin/users', icon: <Users className={icon} aria-hidden="true" /> },
                  ...(isSuperAdmin ? [{ label: 'Plans & pricing', href: '/admin/billing/plans', icon: <BadgeDollarSign className={icon} aria-hidden="true" /> }] : []),
                  ...(isSuperAdmin ? [{ label: 'Search engines', href: '/admin/search-engines', icon: <SearchCheck className={icon} aria-hidden="true" /> }] : []),
                  { label: 'Payments', href: '/admin/payments', icon: <CreditCard className={icon} aria-hidden="true" /> },
                  { label: 'Sponsored', href: '/admin/featured', icon: <Megaphone className={icon} aria-hidden="true" /> },
                  { label: 'Sponsor inquiries', href: '/admin/sponsorship-inquiries', icon: <Handshake className={icon} aria-hidden="true" /> },
                  { label: 'Analytics', href: '/admin/analytics', icon: <BarChart3 className={icon} aria-hidden="true" /> },
                  { label: 'Audit Logs', href: '/admin/audit-logs', icon: <FileText className={icon} aria-hidden="true" /> },
              ]
            : []),
        { label: 'Moderation', href: '/moderation', icon: <ShieldCheck className={icon} aria-hidden="true" /> },
        ...(isAdmin ? [{ label: 'Settings', href: '/admin/settings', icon: <Settings className={icon} aria-hidden="true" /> }] : []),
    ];

    return (
        <PublicLayout>
            <SidebarShell title="Admin" items={items}>
                <AdminFlash />
                {children}
            </SidebarShell>
        </PublicLayout>
    );
}
