import { formatDateTime } from '@/lib/format';
import Breadcrumbs, { Crumb } from '@/Components/seo/Breadcrumbs';
import { scoreTone } from '@/Components/tools/SeoReportView';
import { UrlForm } from '@/Components/tools/UrlForm';
import PublicLayout from '@/Layouts/PublicLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface ScanRow {
    id: string;
    host: string;
    status: 'queued' | 'running' | 'done' | 'failed';
    score: number | null;
    pages: number;
    created_at: string;
}

interface Props {
    scans: ScanRow[];
    limits: { max_pages: number; per_day: number; used_today: number; keep_days: number };
    seo: { title: string; breadcrumbs: Crumb[] };
}

const statusLabel = { queued: 'Waiting', running: 'Scanning…', done: 'Done', failed: 'Failed' };

export default function SiteScan({ scans, limits, seo }: Props) {
    const signedIn = Boolean((usePage().props as { auth?: { user?: unknown } }).auth?.user);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const start = (url: string) =>
        router.post(
            '/tools/site-scan',
            { url },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setError(null);
                },
                onError: (errors) => setError(errors.url ?? 'Something went wrong. Please try again.'),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <PublicLayout>
            <Head title={seo.title} />
            <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <Breadcrumbs items={seo.breadcrumbs} className="mb-4" />
                <h1 className="text-3xl font-semibold tracking-tight">Site Scan</h1>
                <p className="mt-3 text-base text-muted-foreground">
                    Check up to {limits.max_pages} pages of your website in one go. We follow your sitemap and links, score every page, and point out the
                    problems they share.
                </p>

                <div className="mt-8">
                    {signedIn ? (
                        <>
                            <UrlForm label="Website to scan" cta="Scan site" busy={busy} error={error} onSubmit={start} />
                            <p className="mt-3 text-xs text-muted-foreground">
                                {Math.max(0, limits.per_day - limits.used_today)} of {limits.per_day} scans left today. Only you can see your reports; they are
                                deleted after {limits.keep_days} days.
                            </p>
                        </>
                    ) : (
                        <div className="rounded-xl border border-border bg-surface p-6">
                            <p className="font-medium">Sign in to scan your website</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                It's free. Your report is saved to your account and nobody else can open it.
                            </p>
                            <div className="mt-4 flex flex-wrap items-center gap-4">
                                <a
                                    href="/tools/site-scan/start"
                                    rel="nofollow"
                                    className="inline-flex h-10 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                                >
                                    Log in and scan
                                </a>
                                <Link href="/register" className="text-sm font-medium text-primary hover:underline">
                                    Create a free account
                                </Link>
                            </div>
                        </div>
                    )}
                </div>

                {scans.length > 0 && (
                    <section className="mt-10" aria-labelledby="my-scans">
                        <h2 id="my-scans" className="text-lg font-semibold">
                            Your reports
                        </h2>
                        <ul className="mt-3 divide-y divide-border rounded-xl border border-border bg-surface">
                            {scans.map((s) => (
                                <li key={s.id}>
                                    <Link href={`/tools/site-scan/${s.id}`} className="flex items-center gap-4 px-5 py-4 hover:bg-muted/40">
                                        <span
                                            className={cn(
                                                'w-10 shrink-0 text-center text-xl font-bold tabular-nums',
                                                s.score !== null ? scoreTone(s.score).text : 'text-muted-foreground',
                                            )}
                                        >
                                            {s.score ?? '–'}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{s.host}</span>
                                            <span className="block text-xs text-muted-foreground">
                                                {formatDateTime(s.created_at)} · {s.pages} {s.pages === 1 ? 'page' : 'pages'}
                                            </span>
                                        </span>
                                        <span className="text-sm text-muted-foreground">{statusLabel[s.status]}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="mt-12">
                    <h2 className="text-lg font-semibold">What the scan looks for</h2>
                    <ul className="mt-3 grid gap-3 text-sm text-muted-foreground sm:grid-cols-2">
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">Broken pages</strong>
                            Pages that answer with an error, and the pages that link to them.
                        </li>
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">Duplicate titles and descriptions</strong>
                            Pages search engines cannot tell apart.
                        </li>
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">Pages nothing links to</strong>
                            Addresses found only in your sitemap.
                        </li>
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">Indexing conflicts</strong>
                            Pages in your sitemap that tell search engines to stay away.
                        </li>
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">Shared problems</strong>
                            Issues that repeat across pages, so one template fix clears them all.
                        </li>
                        <li className="rounded-lg border border-border p-4">
                            <strong className="block text-foreground">More than 30 checks per page</strong>
                            The full SEO Checker report for every page we scan.
                        </li>
                    </ul>
                    <p className="mt-4 text-sm text-muted-foreground">
                        The scan respects your robots.txt. For a single page without an account, use the{' '}
                        <Link href="/tools/seo-checker" className="font-medium text-primary hover:underline">
                            SEO Checker
                        </Link>
                        .
                    </p>
                </section>
            </div>
        </PublicLayout>
    );
}
