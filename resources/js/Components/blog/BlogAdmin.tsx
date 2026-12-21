import { Badge, BadgeVariant } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { cn } from '@/lib/utils';
import { Link, router, usePage } from '@inertiajs/react';
import { ReactNode, useEffect } from 'react';

export type Mode = 'manual' | 'immediate' | 'scheduled';

export const modeLabels: Record<Mode, string> = {
    manual: 'Manual approval',
    immediate: 'Fully automatic',
    scheduled: 'Scheduled automatic',
};

export const formatLabels: Record<string, string> = {
    guide: 'How-to or guide',
    roundup: 'Tool roundup',
    comparison: 'Comparison',
    spotlight: 'Product spotlight',
    trends: 'Trends',
};

const tabs = [
    { label: 'Posts', href: '/admin/blog' },
    { label: 'Automation', href: '/admin/blog/automation' },
    { label: 'Calendar', href: '/admin/blog/calendar' },
    { label: 'Topics', href: '/admin/blog/topics' },
    { label: 'History', href: '/admin/blog/runs' },
    { label: 'Categories & tags', href: '/admin/blog/taxonomy' },
    { label: 'Settings', href: '/admin/blog/settings', superAdmin: true },
];

/** Title, actions and tabs shared by all blog admin pages. */
export function BlogHeader({ title, description, actions }: { title: string; description?: string; actions?: ReactNode }) {
    const { url, props } = usePage();
    const path = url.split('?')[0];

    return (
        <>
            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {description && <p className="mt-1 max-w-2xl text-sm text-muted-foreground">{description}</p>}
                </div>
                {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
            </div>
            <nav aria-label="Blog" className="mb-6 flex gap-1 overflow-x-auto border-b border-border">
                {tabs
                    .filter((t) => !t.superAdmin || (props.auth as { is_super_admin?: boolean })?.is_super_admin)
                    .map((t) => {
                        const active = t.href === '/admin/blog' ? path === t.href : path.startsWith(t.href);
                        return (
                            <Link
                                key={t.href}
                                href={t.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium',
                                    active ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t.label}
                            </Link>
                        );
                    })}
            </nav>
        </>
    );
}

const statuses: Record<string, { label: string; variant: BadgeVariant }> = {
    planned: { label: 'Planned', variant: 'outline' },
    queued: { label: 'Queued', variant: 'default' },
    generating: { label: 'Generating', variant: 'primary' },
    optimizing: { label: 'Optimizing', variant: 'primary' },
    running: { label: 'Running', variant: 'primary' },
    awaiting_approval: { label: 'Awaiting approval', variant: 'warning' },
    review: { label: 'Awaiting approval', variant: 'warning' },
    scheduled: { label: 'Scheduled', variant: 'default' },
    published: { label: 'Published', variant: 'success' },
    succeeded: { label: 'Succeeded', variant: 'success' },
    failed: { label: 'Failed', variant: 'destructive' },
    cancelled: { label: 'Cancelled', variant: 'outline' },
    missed: { label: 'Missed', variant: 'outline' },
    draft: { label: 'Draft', variant: 'default' },
};

export function BlogStatus({ status }: { status: string }) {
    const s = statuses[status] ?? { label: status, variant: 'outline' as BadgeVariant };
    return (
        <Badge variant={s.variant} className="whitespace-nowrap">
            {s.label}
        </Badge>
    );
}

export function Stat({ label, value, hint, href }: { label: string; value: ReactNode; hint?: ReactNode; href?: string }) {
    const body = (
        <Card className={cn('h-full p-4', href && 'transition-colors hover:border-primary/50')}>
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
            {hint && <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>}
        </Card>
    );
    return href ? <Link href={href}>{body}</Link> : body;
}

/** Date and time in the blog's own timezone, so the page agrees with the settings. */
export function inZone(iso: string | null | undefined, timeZone: string): string {
    if (!iso) return '';
    return new Date(iso).toLocaleString('en-GB', { timeZone, weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

/** Local time without a zone ("2026-12-21T09:00"), as the server sends it for form fields. */
export function wallTime(local: string | null | undefined): string {
    return local ? `${new Date(`${local}:00Z`).toLocaleDateString('en-GB', { timeZone: 'UTC', day: 'numeric', month: 'short' })}, ${local.slice(11, 16)}` : '';
}

export function money(value: number | null | undefined): string {
    if (value === null || value === undefined) return '–';
    return value !== 0 && Math.abs(value) < 0.1 ? `$${value.toFixed(4)}` : `$${value.toFixed(2)}`;
}

export function duration(seconds: number | null): string {
    if (seconds === null) return '–';
    return seconds < 90 ? `${seconds} s` : `${Math.round(seconds / 60)} min`;
}

export const daysBetween = (from: string, to: string): string[] => {
    const out: string[] = [];
    for (let t = Date.parse(`${from}T00:00:00Z`); t <= Date.parse(`${to}T00:00:00Z`); t += 86_400_000) out.push(new Date(t).toISOString().slice(0, 10));
    return out;
};

export const shiftMonth = (month: string, by: number): string => {
    const [y, m] = month.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1 + by, 1)).toISOString().slice(0, 7);
};

/** Reloads the given props while something is running. Only the display depends on it; the work happens on the server. */
export function useLiveReload(active: boolean, only: string[], ms = 8000) {
    const key = only.join(',');
    useEffect(() => {
        if (!active) return;
        const id = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: key.split(',') });
        }, ms);
        return () => window.clearInterval(id);
    }, [active, key, ms]);
}
