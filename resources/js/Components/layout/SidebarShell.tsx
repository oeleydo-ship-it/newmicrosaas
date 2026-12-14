import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import { ReactNode } from 'react';

export interface SidebarItem {
    label: string;
    href: string;
    icon?: ReactNode;
    /** Small count shown after the label (e.g. unread notifications); hidden when 0. */
    badge?: number;
    /** Other paths that should highlight this item. */
    also?: string[];
}

/** Responsive sidebar + content: sidebar collapses to a horizontal scroller on mobile. */
export function SidebarShell({ title, items, children }: { title: string; items: SidebarItem[]; children: ReactNode }) {
    const { ziggy } = usePage().props as { ziggy: { location: string } };
    const path = typeof window === 'undefined' ? new URL(ziggy.location).pathname : window.location.pathname;

    return (
        <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-8 sm:px-6 lg:flex-row lg:px-8">
            <nav aria-label={title} className="lg:w-56 lg:shrink-0">
                <h2 className="mb-2 hidden px-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground lg:block">{title}</h2>
                <ul className="flex gap-1 overflow-x-auto lg:flex-col">
                    {items.map((item) => {
                        const active = path === item.href || (item.also ?? []).includes(path);
                        return (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'flex items-center gap-2 whitespace-nowrap rounded-md px-3 py-2 text-sm font-medium',
                                        active ? 'bg-primary-soft text-primary' : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    )}
                                >
                                    {item.icon}
                                    {item.label}
                                    {item.badge ? (
                                        <span className="ml-auto rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground">
                                            {item.badge}
                                            <span className="sr-only"> unread</span>
                                        </span>
                                    ) : null}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>
            <div className="min-w-0 flex-1">{children}</div>
        </div>
    );
}
