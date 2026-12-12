import { Button } from '@/Components/ui/Button';
import { cn } from '@/lib/utils';
import { primaryNav, searchHref, submitHref } from '@/lib/nav';
import { PageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Menu, Search, X } from 'lucide-react';
import { useState } from 'react';
import { SearchBox } from '@/Components/domain/SearchBox';
import { Logo } from './Logo';
import { ThemeToggle } from './ThemeToggle';
import { UserMenu } from './UserMenu';

const linkClass = 'rounded-md px-3 py-2 text-sm font-medium text-muted-foreground hover:text-foreground';

export function SiteNav() {
    const { auth, ziggy } = usePage<PageProps>().props;
    const user = auth.user;
    const [open, setOpen] = useState(false);
    const path = typeof window === 'undefined' ? new URL(ziggy.location).pathname : window.location.pathname;
    const isActive = (href: string) => path === href || path.startsWith(`${href}/`);

    return (
        <header className="sticky top-0 z-40 border-b border-border bg-surface/90 backdrop-blur supports-[backdrop-filter]:bg-surface/75">
            <div className="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 sm:px-6 lg:px-8">
                <Logo />

                <nav aria-label="Primary" className="ml-4 hidden items-center gap-1 lg:flex">
                    {primaryNav.map((item) => (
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

                <div className="ml-auto flex items-center gap-1 sm:gap-2">
                    <SearchBox variant="nav" label="Search products" placeholder="Search..." className="hidden w-48 md:block lg:w-64" />
                    <Button asChild variant="ghost" size="icon" className="md:hidden">
                        <Link href={searchHref} aria-label="Search">
                            <Search className="h-4 w-4" aria-hidden="true" />
                        </Link>
                    </Button>
                    <ThemeToggle />
                    <Button asChild size="sm" className="hidden sm:inline-flex">
                        <Link href={submitHref}>Submit Product</Link>
                    </Button>
                    {user ? (
                        <UserMenu user={user} />
                    ) : (
                        <div className="hidden items-center gap-1 lg:flex">
                            <Button asChild variant="ghost" size="sm">
                                <Link href={route('login')}>Log in</Link>
                            </Button>
                            <Button asChild variant="secondary" size="sm">
                                <Link href={route('register')}>Register</Link>
                            </Button>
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
                        {primaryNav.map((item) => (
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
