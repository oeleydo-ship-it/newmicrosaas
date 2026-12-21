import { formatDate, formatDateTime } from '@/lib/format';
import Breadcrumbs from '@/Components/seo/Breadcrumbs';
import { scoreTone } from '@/Components/tools/SeoReportView';
import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { pathOf } from '@/lib/urlPath';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Info, Loader2, XCircle } from 'lucide-react';
import { useEffect } from 'react';

export interface ScanIssue {
    id: string;
    severity: 'fail' | 'warn' | 'info';
    title: string;
    detail: string;
    items: { label: string; urls: string[] }[];
}

export interface ScanPage {
    id: number;
    url: string;
    title: string | null;
    status: 'pending' | 'done' | 'error' | 'skipped';
    status_code: number | null;
    score: number | null;
    rendered: boolean;
    error: string | null;
    fails: number;
    warns: number;
}

interface Props {
    scan: {
        id: string;
        url: string;
        host: string;
        status: 'queued' | 'running' | 'done' | 'failed';
        score: number | null;
        error: string | null;
        issues: ScanIssue[];
        max_pages: number;
        sitemap_count: number;
        created_at: string;
        finished_at: string | null;
        expires_at: string;
    };
    pages: ScanPage[];
}

const severityIcon = {
    fail: <XCircle className="h-5 w-5 shrink-0 text-destructive" aria-label="Problem" />,
    warn: <AlertTriangle className="h-5 w-5 shrink-0 text-warning" aria-label="Warning" />,
    info: <Info className="h-5 w-5 shrink-0 text-muted-foreground" aria-label="Note" />,
};
const severityOrder = { fail: 0, warn: 1, info: 2 };

export default function SiteScanReport({ scan, pages }: Props) {
    const running = scan.status === 'queued' || scan.status === 'running';
    const finishedPages = pages.filter((p) => p.status !== 'pending').length;

    useEffect(() => {
        if (!running) return;
        const timer = setInterval(() => {
            if (!document.hidden) router.reload({ only: ['scan', 'pages'] });
        }, 3000);
        return () => clearInterval(timer);
    }, [running]);

    const remove = () => {
        if (window.confirm('Delete this report? This cannot be undone.')) router.delete(`/tools/site-scan/${scan.id}`);
    };
    const tone = scan.score !== null ? scoreTone(scan.score) : null;
    const issues = [...scan.issues].sort((a, b) => severityOrder[a.severity] - severityOrder[b.severity]);

    return (
        <PublicLayout>
            <Head title={`Site scan: ${scan.host}`} />
            <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
                <Breadcrumbs
                    items={[
                        { name: 'Free tools', url: '/tools' },
                        { name: 'Site Scan', url: '/tools/site-scan' },
                        { name: scan.host, url: `/tools/site-scan/${scan.id}` },
                    ]}
                    className="mb-4"
                />
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="break-words text-3xl font-semibold tracking-tight">{scan.host}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Scanned {formatDateTime(scan.created_at)} · only you can see this report · deleted on{' '}
                            {formatDate(scan.expires_at)}
                        </p>
                    </div>
                    <Button variant="ghost" size="sm" onClick={remove}>
                        Delete report
                    </Button>
                </div>

                <div aria-live="polite" className="mt-8">
                    {running && (
                        <section className="rounded-xl border border-border bg-surface p-6">
                            <p className="flex items-center gap-2 font-medium">
                                <Loader2 className="h-5 w-5 animate-spin text-primary" aria-hidden="true" />
                                {scan.status === 'queued' ? 'Waiting to start…' : `Scanning: ${finishedPages} of ${pages.length} pages found so far`}
                            </p>
                            <progress
                                className="mt-4 h-2 w-full overflow-hidden rounded-full accent-primary"
                                value={finishedPages}
                                max={Math.max(1, pages.length)}
                                aria-label="Scan progress"
                            />
                            <p className="mt-3 text-sm text-muted-foreground">You can leave this page. The report will be under “Your reports”.</p>
                        </section>
                    )}
                    {scan.status === 'failed' && (
                        <section role="alert" className="rounded-xl border border-destructive/40 bg-destructive/10 p-6">
                            <p className="font-medium">The scan did not finish</p>
                            <p className="mt-1 text-sm text-muted-foreground">{scan.error ?? 'It stopped unexpectedly. Please try again.'}</p>
                            <Link href="/tools/site-scan" className="mt-3 inline-block text-sm font-medium text-primary hover:underline">
                                Start another scan
                            </Link>
                        </section>
                    )}
                    {scan.status === 'done' && tone && (
                        <section aria-label="Site score" className="flex flex-col gap-6 rounded-xl border border-border bg-surface p-6 sm:flex-row sm:items-center">
                            <div className="text-center sm:w-40">
                                <p className={cn('text-5xl font-bold tabular-nums', tone.text)}>{scan.score}</p>
                                <p className="mt-1 text-sm text-muted-foreground">/ 100 · {tone.label}</p>
                            </div>
                            <div className="text-sm">
                                <p>
                                    {pages.filter((p) => p.status === 'done').length} pages checked, {pages.filter((p) => p.status === 'error').length} did not load
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    The average page score, minus points for site-wide problems.
                                    {pages.length >= scan.max_pages && ` The scan stops at ${scan.max_pages} pages.`}
                                    {scan.sitemap_count > 0 && ` Your sitemap lists ${scan.sitemap_count >= 500 ? '500 or more' : scan.sitemap_count} pages.`}
                                </p>
                            </div>
                        </section>
                    )}
                </div>

                {scan.status === 'done' && (
                    <section className="mt-8" aria-labelledby="site-issues">
                        <h2 id="site-issues" className="text-lg font-semibold">
                            Site-wide findings
                        </h2>
                        {issues.length === 0 ? (
                            <p className="mt-3 text-sm text-muted-foreground">No site-wide problems in the pages we scanned.</p>
                        ) : (
                            <ul className="mt-3 divide-y divide-border rounded-xl border border-border bg-surface">
                                {issues.map((issue) => (
                                    <li key={issue.id} className="flex gap-3 px-5 py-4">
                                        {severityIcon[issue.severity]}
                                        <div className="min-w-0 flex-1">
                                            <h3 className="font-medium">{issue.title}</h3>
                                            <p className="mt-0.5 text-sm text-muted-foreground">{issue.detail}</p>
                                            {issue.items.length > 0 && (
                                                <details className="mt-2 text-sm">
                                                    <summary className="cursor-pointer font-medium text-primary">
                                                        Show {issue.items.length} {issue.items.length === 1 ? 'item' : 'items'}
                                                    </summary>
                                                    <ul className="mt-2 space-y-2">
                                                        {issue.items.map((item, i) => (
                                                            <li key={i} className="break-all">
                                                                {item.label}
                                                                {item.urls.length > 0 && (
                                                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                                                        {issue.id === 'broken' || issue.id === 'redirecting' ? 'Linked from ' : ''}
                                                                        {item.urls.map(pathOf).join(', ')}
                                                                    </span>
                                                                )}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </details>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {pages.length > 0 && (
                    <section className="mt-8" aria-labelledby="scanned-pages">
                        <h2 id="scanned-pages" className="text-lg font-semibold">
                            Pages
                        </h2>
                        <ul className="mt-3 divide-y divide-border rounded-xl border border-border bg-surface">
                            {pages.map((p) => {
                                const body = (
                                    <>
                                        <span
                                            className={cn(
                                                'w-10 shrink-0 text-center text-lg font-bold tabular-nums',
                                                p.score !== null ? scoreTone(p.score).text : 'text-muted-foreground',
                                            )}
                                        >
                                            {p.score ?? '–'}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{pathOf(p.url)}</span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {p.error ?? p.title ?? (p.status === 'pending' ? 'Waiting…' : 'No title')}
                                            </span>
                                        </span>
                                        {p.status === 'done' && (
                                            <span className="shrink-0 text-right text-xs text-muted-foreground">
                                                <span className="text-destructive">{p.fails} failed</span> · <span className="text-warning">{p.warns} warnings</span>
                                                {p.rendered && <span className="block">Opened in a browser</span>}
                                            </span>
                                        )}
                                    </>
                                );
                                return (
                                    <li key={p.id}>
                                        {p.status === 'done' ? (
                                            <Link href={`/tools/site-scan/${scan.id}/pages/${p.id}`} className="flex items-center gap-4 px-5 py-3 hover:bg-muted/40">
                                                {body}
                                            </Link>
                                        ) : (
                                            <div className="flex items-center gap-4 px-5 py-3">{body}</div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
