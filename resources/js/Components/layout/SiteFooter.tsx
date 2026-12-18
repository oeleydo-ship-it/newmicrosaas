import { footerGroups } from '@/lib/nav';
import { Link, usePage } from '@inertiajs/react';
import { Logo, useBranding } from './Logo';

export function SiteFooter() {
    const { name, tagline } = useBranding();
    const { cms } = usePage().props as unknown as {
        cms?: { footer_pages?: { label: string; href: string; group: string }[] };
    };
    const extraPages = cms?.footer_pages ?? [];
    const groups = footerGroups.map((g) => {
        const dynamic = extraPages
            .filter((p) => p.group === g.title && !g.links.some((l) => l.href === p.href))
            .map((p) => ({ label: p.label, href: p.href }));
        return { ...g, links: [...g.links, ...dynamic] };
    });

    return (
        <footer className="mt-12 border-t border-border bg-surface">
            <div className="mx-auto w-full max-w-[1440px] px-4 py-12 sm:px-6 lg:px-8 xl:px-10">
                <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="lg:col-span-1">
                        <Logo />
                        <p className="mt-3 max-w-xs text-sm text-muted-foreground">
                            {tagline}
                        </p>
                    </div>
                    <div className="grid grid-cols-2 gap-8 sm:grid-cols-3 sm:col-span-2 lg:col-span-4 xl:grid-cols-5">
                        {groups.map((group) => (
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
                    &copy; {new Date().getFullYear()} {name}. All rights reserved.
                </p>
            </div>
        </footer>
    );
}
