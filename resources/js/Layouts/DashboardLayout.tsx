import { SidebarShell } from '@/Components/layout/SidebarShell';
import { LayoutDashboard, UserRound } from 'lucide-react';
import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

export default function DashboardLayout({ children }: PropsWithChildren) {
    return (
        <PublicLayout>
            <SidebarShell
                title="Dashboard"
                items={[
                    { label: 'Overview', href: '/dashboard', icon: <LayoutDashboard className="h-4 w-4" aria-hidden="true" /> },
                    { label: 'Profile', href: '/profile', icon: <UserRound className="h-4 w-4" aria-hidden="true" /> },
                ]}
            >
                {children}
            </SidebarShell>
        </PublicLayout>
    );
}
