import { SeoReport, SeoReportView } from '@/Components/tools/SeoReportView';
import { UrlForm } from '@/Components/tools/UrlForm';
import PublicLayout from '@/Layouts/PublicLayout';
import { runTool, ToolError } from '@/lib/toolsApi';
import { Head, Link } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';

const POLL_MS = 2500;
const MAX_POLLS = 30;

export default function SeoChecker() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [report, setReport] = useState<SeoReport | null>(null);
    const renderedKey = report?.rendered_key;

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

    // Pages built with JavaScript are audited again in a browser; swap that report in when it is ready.
    useEffect(() => {
        if (!renderedKey) return;
        let stopped = false;
        let polls = 0;
        let timer: ReturnType<typeof setTimeout>;
        const giveUp = () => setReport((r) => (r?.rendered_key === renderedKey ? { ...r, rendered_key: undefined } : r));
        const poll = async () => {
            polls++;
            const data = await fetch(`/tools/seo-checker/rendered/${renderedKey}`, { headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? r.json() : null))
                .catch(() => null);
            if (stopped) return;
            if (data?.status === 'done') setReport(data.report as SeoReport);
            else if (data?.status === 'unavailable' || polls >= MAX_POLLS) giveUp();
            else timer = setTimeout(poll, POLL_MS);
        };
        timer = setTimeout(poll, POLL_MS);
        return () => {
            stopped = true;
            clearTimeout(timer);
        };
    }, [renderedKey]);

    return (
        <PublicLayout>
            <Head title="Free SEO Checker: audit any page">
                <meta
                    head-key="description"
                    name="description"
                    content="Free SEO checker: more than 30 checks on titles, headings, indexing, speed, structured data and social cards, with a score and fixes."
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
                    Run more than 30 SEO checks on any page and get a score with clear, prioritised fixes.
                </p>

                <div className="mt-8">
                    <UrlForm label="Page to audit" cta="Analyze SEO" busy={busy} error={error} onSubmit={analyze} />
                    {busy && <p className="mt-3 text-sm text-muted-foreground">Fetching the page, robots.txt and sitemap. This can take a few seconds…</p>}
                </div>

                <div aria-live="polite">
                    {report && (
                        <div className="mt-8">
                            {renderedKey && (
                                <p className="mb-4 flex items-center gap-2 rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                                    <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                                    This page looks built with JavaScript. Opening it in a browser for a more accurate result…
                                </p>
                            )}
                            <SeoReportView report={report} />
                            {report.checked_at && (
                                <p className="mt-6 text-xs text-muted-foreground">
                                    Checked {new Date(report.checked_at).toLocaleString()} · results are cached for 10 minutes.
                                </p>
                            )}
                        </div>
                    )}
                </div>

                <section className="mt-12 rounded-xl border border-border bg-muted/40 p-6">
                    <h2 className="text-lg font-semibold">Check your whole website</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Site Scan follows your sitemap and links, finds broken pages and duplicate titles, and keeps the report in your account.
                    </p>
                    <Link href="/tools/site-scan" className="mt-4 inline-block text-sm font-medium text-primary hover:underline">
                        Scan my website →
                    </Link>
                </section>

                <section className="mt-6 rounded-xl border border-border bg-muted/40 p-6">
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
