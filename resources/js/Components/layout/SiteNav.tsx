import { SearchBox } from '@/Components/domain/SearchBox';
import { Button } from '@/Components/ui/Button';
import { primaryNav, searchHref, submitHref } from '@/lib/nav';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Menu, Search, Shuffle, X } from 'lucide-react';
import { useState } from 'react';
import { Logo } from './Logo';
import { UserMenu } from './UserMenu';

const linkClass = 'rounded-md px-2.5 py-1.5 text-[13.5px] font-medium text-muted-foreground transition-colors hover:text-foreground';

export function SiteNav() {
    const pageProps = usePage().props as unknown as PageProps & {
        cms?: { nav_pages?: { label: string; href: string }[] };
    };
    const { auth, ziggy } = pageProps;
    const navItems = [
        ...primaryNav,
        ...(pageProps.cms?.nav_pages ?? []).filter((p) => !primaryNav.some((n) => n.href === p.href)),
    ];
    const user = auth?.user ?? null;
    const [open, setOpen] = useState(false);
    const path = typeof window === 'undefined' ? (ziggy?.location ? new URL(ziggy.location).pathname : '/') : window.location.pathname;
    const isActive = (href: string) => !href.includes('#') && (path === href || path.startsWith(`${href}/`));

    return (
        <header className="sticky top-0 z-40 border-b border-border bg-surface">
            <div className="mx-auto flex h-16 w-full max-w-[1440px] items-center gap-4 px-4 sm:px-6 lg:px-8 xl:px-10">
                {/* Left: Logo + Search input */}
                <div className="flex min-w-0 items-center gap-4 lg:gap-6">
                    <Logo />
                    <SearchBox
                        variant="nav"
                        label="Search products"
                        placeholder="Search startups, tools, and founders..."
                        className="hidden w-[240px] md:block lg:w-[320px] xl:w-[400px]"
                    />
                </div>

                {/* Right: Nav links + Submit CTA + Avatar */}
                <div className="ml-auto flex items-center gap-2 sm:gap-3">
                    <nav aria-label="Primary" className="mr-1 hidden items-center gap-1 lg:flex">
                        {navItems.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={isActive(item.href) ? 'page' : undefined}
                                className={cn(linkClass, isActive(item.href) && 'text-foreground')}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>

                    <Button asChild variant="ghost" size="icon" className="md:hidden">
                        <Link href={searchHref} aria-label="Search">
                            <Search className="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </Button>

                    <Button asChild variant="ghost" size="icon" className="hidden sm:inline-flex">
                        <a href="/random" title="Random Micro-SaaS" aria-label="Discover a random Micro-SaaS">
                            <Shuffle className="h-4 w-4" aria-hidden="true" />
                        </a>
                    </Button>

                    <Link
                        href={submitHref}
                        className="hidden h-9 items-center justify-center rounded-lg bg-primary px-4 text-[13.5px] font-medium text-primary-foreground transition-colors hover:bg-primary-hover sm:inline-flex"
                    >
                        Submit Product
                    </Link>

                    {user ? (
                        <UserMenu user={user} />
                    ) : (
                        <div className="hidden items-center gap-2 lg:flex">
                            <Link href={route('login')} className="px-2.5 py-1.5 text-[13.5px] font-medium text-muted-foreground hover:text-foreground">
                                Log in
                            </Link>
                            <Link
                                href={route('register')}
                                className="inline-flex h-9 items-center justify-center rounded-lg border border-border bg-surface px-3.5 text-[13.5px] font-medium text-foreground transition-colors hover:bg-muted"
                            >
                                Register
                            </Link>
                        </div>
                    )}

                    <Button
                        variant="ghost"
                        size="icon"
                        className="lg:hidden"
                        aria-label={open ? 'Close menu' : 'Open menu'}
                        aria-expanded={open}
                        aria-controls="mobile-menu"
                        onClick={() => setOpen((v) => !v)}
                    >
                        {open ? <X className="h-5 w-5" aria-hidden="true" /> : <Menu className="h-5 w-5" aria-hidden="true" />}
                    </Button>
                </div>
            </div>

            {open && (
                <nav id="mobile-menu" aria-label="Mobile" className="border-t border-border bg-surface px-4 py-3 lg:hidden">
                    <ul className="flex flex-col gap-1">
                        {navItems.map((item) => (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    aria-current={isActive(item.href) ? 'page' : undefined}
                                    className={cn(linkClass, 'block', isActive(item.href) && 'text-foreground')}
                                    onClick={() => setOpen(false)}
                                >
                                    {item.label}
                                </Link>
                            </li>
                        ))}
                        <li className="pt-2">
                            <Button asChild className="w-full">
                                <Link href={submitHref}>Submit Product</Link>
                            </Button>
                        </li>
                        {!user && (
                            <li className="flex gap-2 pt-1">
                                <Button asChild variant="secondary" className="flex-1">
                                    <Link href={route('login')}>Log in</Link>
                                </Button>
                                <Button asChild variant="secondary" className="flex-1">
                                    <Link href={route('register')}>Register</Link>
                                </Button>
                            </li>
                        )}
                    </ul>
                </nav>
            )}
        </header>
    );
}
