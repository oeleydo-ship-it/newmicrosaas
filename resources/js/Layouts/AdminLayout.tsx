import { SidebarShell } from '@/Components/layout/SidebarShell';
import { LayoutDashboard, Settings, ShieldCheck } from 'lucide-react';
import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

export default function AdminLayout({ children }: PropsWithChildren) {
    return (
        <PublicLayout>
            <SidebarShell
                title="Admin"
                items={[
                    { label: 'Overview', href: '/admin', icon: <LayoutDashboard className="h-4 w-4" aria-hidden="true" /> },
                    { label: 'Moderation', href: '/moderation', icon: <ShieldCheck className="h-4 w-4" aria-hidden="true" /> },
                    { label: 'Settings', href: '/admin/settings', icon: <Settings className="h-4 w-4" aria-hidden="true" /> },
                ]}
            >
                {children}
            </SidebarShell>
        </PublicLayout>
    );
}
