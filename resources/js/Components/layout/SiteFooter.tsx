import { footerGroups } from '@/lib/nav';
import { Link } from '@inertiajs/react';
import { Logo, appName } from './Logo';

export function SiteFooter() {
    return (
        <footer className="border-t border-border bg-surface">
            <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="lg:col-span-1">
                        <Logo />
                        <p className="mt-3 max-w-xs text-sm text-muted-foreground">
                            The curated directory of AI and SaaS products, reviewed by people who use them.
                        </p>
                    </div>
                    <div className="grid grid-cols-2 gap-8 sm:grid-cols-4 sm:col-span-2 lg:col-span-4">
                        {footerGroups.map((group) => (
                            <nav key={group.title} aria-label={group.title}>
                                <h2 className="text-sm font-semibold">{group.title}</h2>
                                <ul className="mt-3 space-y-2">
                                    {group.links.map((link) => (
                                        <li key={link.label}>
                                            <Link href={link.href} className="rounded-sm text-sm text-muted-foreground hover:text-foreground">
                                                {link.label}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </nav>
                        ))}
                    </div>
                </div>
                <p className="mt-10 border-t border-border pt-6 text-sm text-muted-foreground">
                    &copy; {new Date().getFullYear()} {appName}. All rights reserved.
                </p>
            </div>
        </footer>
    );
}
