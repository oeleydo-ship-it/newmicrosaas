import { SiteFooter } from '@/Components/layout/SiteFooter';
import { SiteNav } from '@/Components/layout/SiteNav';
import { ToastProvider } from '@/Components/ui/Toast';
import { PropsWithChildren } from 'react';

export default function PublicLayout({ children }: PropsWithChildren) {
    return (
        <ToastProvider>
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-foreground"
                >
                    Skip to content
                </a>
                <SiteNav />
                <main id="main-content" className="flex-1">
                    {children}
                </main>
                <SiteFooter />
            </div>
        </ToastProvider>
    );
}
