import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/DropdownMenu';
import { PageProps, User } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function UserMenu({ user }: { user: User }) {
    const { auth } = usePage<PageProps>().props;
    const unread = auth?.unread_notifications ?? 0;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    aria-label="Account menu"
                    className="relative flex h-8 w-8 items-center justify-center rounded-full border border-border bg-muted text-xs font-semibold text-foreground transition-colors hover:border-foreground/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <span aria-hidden="true">{user.name.charAt(0).toUpperCase()}</span>
                    {unread > 0 && (
                        <span
                            className="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full border-2 border-surface bg-primary"
                            aria-hidden="true"
                        />
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuLabel>{user.email}</DropdownMenuLabel>
                {auth?.is_admin && (
                    <DropdownMenuItem asChild>
                        <Link href={route('admin.dashboard')}>Admin Panel</Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link href={route('dashboard')}>Dashboard</Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/dashboard/submissions">My submissions</Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/dashboard/bookmarks">Bookmarks</Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link href="/dashboard/notifications">{unread > 0 ? `Notifications (${unread} unread)` : 'Notifications'}</Link>
                </DropdownMenuItem>
                {auth?.username && (
                    <DropdownMenuItem asChild>
                        <Link href={`/u/${auth.username}`}>Public profile</Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link href="/dashboard/settings">Settings</Link>
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href={route('logout')} method="post" as="button" className="w-full text-left">
                        Log out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
