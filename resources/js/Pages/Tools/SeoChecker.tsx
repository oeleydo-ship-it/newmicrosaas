import { SocialCard, SocialPreview } from '@/Components/tools/SocialPreview';
import { UrlForm } from '@/Components/tools/UrlForm';
import PublicLayout from '@/Layouts/PublicLayout';
import { runTool, ToolError } from '@/lib/toolsApi';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Code2, XCircle } from 'lucide-react';
import { useState } from 'react';

type Status = 'pass' | 'warn' | 'fail';

interface SeoCheck {
    id: string;
    label: string;
    status: Status;
    detail: string;
}

interface SeoReport {
    url: string;
    score: number;
    response_ms: number;
    summary: {
        title: string | null;
        description: string | null;
        h1: string | null;
        words: number;
        images: number;
        status_code: number;
    };
    checks: SeoCheck[];
    social?: SocialCard;
    rendering?: { level: 'none' | 'possible' | 'likely'; words: number; signals: string[]; message: string | null };
    checked_at: string;
}

const statusIcon: Record<Status, JSX.Element> = {
    pass: <CheckCircle2 className="h-5 w-5 shrink-0 text-success" aria-label="Passed" />,
    warn: <AlertTriangle className="h-5 w-5 shrink-0 text-warning" aria-label="Warning" />,
    fail: <XCircle className="h-5 w-5 shrink-0 text-destructive" aria-label="Failed" />,
};

const order: Record<Status, number> = { fail: 0, warn: 1, pass: 2 };

function scoreTone(score: number) {
    if (score >= 80) return { text: 'text-success', label: 'Good' };
    if (score >= 50) return { text: 'text-warning', label: 'Needs work' };
    return { text: 'text-destructive', label: 'Poor' };
}

export default function SeoChecker() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [report, setReport] = useState<SeoReport | null>(null);

    const analyze = async (url: string) => {
        setBusy(true);
        setError(null);
        try {
            setReport(await runTool<SeoReport>('/tools/seo-checker', url));
        } catch (e) {
            setReport(null);
            setError(e instanceof ToolError ? e.message : 'Something went wrong. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    const counts = report
        ? (['pass', 'warn', 'fail'] as Status[]).map((s) => report.checks.filter((c) => c.status === s).length)
        : [0, 0, 0];
    const sorted = report ? [...report.checks].sort((a, b) => order[a.status] - order[b.status]) : [];
    const tone = report ? scoreTone(report.score) : null;

    return (
        <PublicLayout>
            <Head title="Free SEO Checker: audit any page">
                <meta head-key="description"
                    name="description"
                    content="Free SEO checker: audit title, meta description, headings, Open Graph, robots.txt, sitemap and more, with a score and fixes."
                />
            </Head>
            <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <p className="text-sm font-medium text-primary">
                    <Link href="/tools" className="hover:underline">
                        Free tools
                    </Link>
                </p>
                <h1 className="mt-1 text-3xl font-semibold tracking-tight">SEO Checker</h1>
                <p className="mt-3 text-base text-muted-foreground">
                    Run 20 on-page SEO checks on any URL and get a score with clear, prioritised fixes.
                </p>

                <div className="mt-8">
                    <UrlForm label="Page to audit" cta="Analyze SEO" busy={busy} error={error} onSubmit={analyze} />
                    {busy && <p className="mt-3 text-sm text-muted-foreground">Fetching the page, robots.txt and sitemap. This can take a few seconds…</p>}
                </div>

                <div aria-live="polite">
                    {report && tone && (
                        <div className="mt-8 space-y-6">
                            <section className="flex flex-col gap-6 rounded-xl border border-border bg-surface p-6 sm:flex-row sm:items-center">
                                <div className="text-center sm:w-40">
                                    <p className={cn('text-5xl font-bold tabular-nums', tone.text)}>{report.score}</p>
                                    <p className="mt-1 text-sm text-muted-foreground">/ 100 · {tone.label}</p>
                                </div>
                                <div className="min-w-0 flex-1">
                                    <p className="break-all text-sm text-muted-foreground">{report.url}</p>
                                    <p className="mt-2 text-sm">
                                        <span className="font-medium text-success">{counts[0]} passed</span> ·{' '}
                                        <span className="font-medium text-warning">{counts[1]} warnings</span> ·{' '}
                                        <span className="font-medium text-destructive">{counts[2]} failed</span>
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        HTTP {report.summary.status_code} · {report.response_ms} ms · {report.summary.words} words ·{' '}
                                        {report.summary.images} images
                                    </p>
                                </div>
                            </section>

                            <section className="rounded-xl border border-border bg-surface p-6">
                                <h2 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">Search result preview</h2>
                                <div className="mt-3 max-w-xl">
                                    <p className="truncate text-xs text-muted-foreground">{report.url}</p>
                                    <p className="mt-0.5 line-clamp-1 text-lg text-[#1a0dab] dark:text-[#8ab4f8]">
                                        {report.summary.title ?? 'No title tag'}
                                    </p>
                                    <p className="mt-0.5 line-clamp-2 text-sm text-muted-foreground">
                                        {report.summary.description ?? 'No meta description: search engines will pick a snippet from the page.'}
                                    </p>
                                </div>
                            </section>

                            {report.social && <SocialPreview card={report.social} />}

                            {report.rendering && report.rendering.level !== 'none' && report.rendering.message && (
                                <section
                                    role="note"
                                    aria-label="JavaScript rendering notice"
                                    className="flex gap-3 rounded-xl border border-warning/40 bg-warning/10 p-5"
                                >
                                    <Code2 className="mt-0.5 h-5 w-5 shrink-0 text-warning" aria-hidden="true" />
                                    <div>
                                        <p className="font-medium">
                                            {report.rendering.level === 'likely' ? 'Likely' : 'Possibly'} rendered with JavaScript (uncertain)
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">{report.rendering.message}</p>
                                    </div>
                                </section>
                            )}

                            <section className="rounded-xl border border-border bg-surface">
                                <h2 className="border-b border-border px-6 py-4 text-lg font-semibold">Checks</h2>
                                <ul className="divide-y divide-border">
                                    {sorted.map((c) => (
                                        <li key={c.id} className="flex gap-3 px-6 py-4">
                                            {statusIcon[c.status]}
                                            <div className="min-w-0">
                                                <p className="font-medium">{c.label}</p>
                                                <p className="mt-0.5 break-words text-sm text-muted-foreground">{c.detail}</p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                            <p className="text-xs text-muted-foreground">Checked {new Date(report.checked_at).toLocaleString()} · results are cached for 10 minutes.</p>
                        </div>
                    )}
                </div>

                <section className="mt-12 rounded-xl border border-border bg-muted/40 p-6">
                    <h2 className="text-lg font-semibold">Need deeper SEO research?</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Compare keyword research, backlink and rank-tracking tools like Ahrefs, Semrush and Moz.
                    </p>
                    <Link href="/products/ahrefs/alternatives" className="mt-4 inline-block text-sm font-medium text-primary hover:underline">
                        Browse SEO tools →
                    </Link>
                </section>
            </div>
        </PublicLayout>
    );
}
