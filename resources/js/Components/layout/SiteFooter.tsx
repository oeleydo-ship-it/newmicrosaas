import { footerGroups } from '@/lib/nav';
import { Link, usePage } from '@inertiajs/react';
import { Logo, useBranding } from './Logo';

interface FooterLink {
    label: string;
    href: string;
    new_tab?: boolean;
}

interface FooterColumn {
    title: string;
    links: FooterLink[];
}

/** Saved in Admin → Footer (public setting `footer_navigation`); absent until an admin saves it. */
interface FooterSettings {
    columns?: FooterColumn[];
    tagline?: string;
    copyright?: string;
}

const isExternal = (href: string) => /^https?:\/\//i.test(href);

export function SiteFooter() {
    const { name, tagline } = useBranding();
    const { cms, settings } = usePage().props as unknown as {
        cms?: { footer_pages?: { label: string; href: string; group: string }[] };
        settings?: { footer_navigation?: FooterSettings | null };
    };

    const custom = settings?.footer_navigation;
    const baseColumns: FooterColumn[] = Array.isArray(custom?.columns) ? custom.columns : footerGroups;

    // CMS pages flagged "show in footer" are appended to the column whose heading matches their footer group.
    const extraPages = cms?.footer_pages ?? [];
    const groups = baseColumns.map((g) => {
        const dynamic = extraPages
            .filter((p) => p.group === g.title && !g.links.some((l) => l.href === p.href))
            .map((p) => ({ label: p.label, href: p.href }));
        return { ...g, links: [...g.links, ...dynamic] };
    });

    const blurb = custom?.tagline?.trim() || tagline;
    const year = String(new Date().getFullYear());
    const copyright = custom?.copyright?.trim()
        ? custom.copyright.replaceAll('{year}', year).replaceAll('{site}', name)
        : `© ${year} ${name}. All rights reserved.`;

    return (
        <footer className="mt-12 border-t border-border bg-surface">
            <div className="mx-auto w-full max-w-[1440px] px-4 py-12 sm:px-6 lg:px-8 xl:px-10">
                <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-5">
                    <div className="lg:col-span-1">
                        <Logo />
                        {blurb && <p className="mt-3 max-w-xs text-sm text-muted-foreground">{blurb}</p>}
                    </div>
                    <div className="grid grid-cols-2 gap-8 sm:grid-cols-3 sm:col-span-2 lg:col-span-4 xl:grid-cols-5">
                        {groups.map((group, gi) => (
                            <nav key={`${group.title}-${gi}`} aria-label={group.title}>
                                <h2 className="text-sm font-semibold">{group.title}</h2>
                                <ul className="mt-3 space-y-2">
                                    {group.links.map((link, li) => {
                                        const className = 'rounded-sm text-sm text-muted-foreground hover:text-foreground';
                                        const newTab = 'new_tab' in link && link.new_tab === true;
                                        return (
                                            <li key={`${link.href}-${li}`}>
                                                {isExternal(link.href) || newTab ? (
                                                    <a
                                                        href={link.href}
                                                        className={className}
                                                        {...(newTab ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
                                                    >
                                                        {link.label}
                                                    </a>
                                                ) : (
                                                    <Link href={link.href} className={className}>
                                                        {link.label}
                                                    </Link>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </nav>
                        ))}
                    </div>
                </div>
                <p className="mt-10 border-t border-border pt-6 text-sm text-muted-foreground">{copyright}</p>
            </div>
        </footer>
    );
}
