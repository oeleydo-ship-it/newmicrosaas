import { UrlForm } from '@/Components/tools/UrlForm';
import PublicLayout from '@/Layouts/PublicLayout';
import { runTool, ToolError } from '@/lib/toolsApi';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';
import { useState } from 'react';

interface UptimeResult {
    url: string;
    is_up: boolean;
    status_code: number | null;
    response_ms: number;
    final_url: string | null;
    redirects: number;
    message: string | null;
    checked_at: string;
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border border-border p-4">
            <dt className="text-xs uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-1 break-all text-lg font-semibold">{value}</dd>
        </div>
    );
}

export default function UptimeChecker() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<UptimeResult | null>(null);

    const check = async (url: string) => {
        setBusy(true);
        setError(null);
        try {
            setResult(await runTool<UptimeResult>('/tools/uptime-checker', url));
        } catch (e) {
            setResult(null);
            setError(e instanceof ToolError ? e.message : 'Something went wrong. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <PublicLayout>
            <Head title="Website Uptime Checker: is it down?">
                <meta head-key="description" name="description" content="Free uptime checker: see instantly if a website is up or down, with HTTP status code and response time." />
            </Head>
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <p className="text-sm font-medium text-primary">
                    <Link href="/tools" className="hover:underline">
                        Free tools
                    </Link>
                </p>
                <h1 className="mt-1 text-3xl font-semibold tracking-tight">Uptime Checker</h1>
                <p className="mt-3 text-base text-muted-foreground">Is it down for everyone or just you? Enter a website to check it from our servers.</p>

                <div className="mt-8">
                    <UrlForm label="Website to check" cta="Check status" busy={busy} error={error} onSubmit={check} />
                </div>

                <div aria-live="polite">
                    {result && (
                        <section className="mt-8 rounded-xl border border-border bg-surface p-6">
                            <div className="flex items-center gap-3">
                                {result.is_up ? (
                                    <CheckCircle2 className="h-8 w-8 text-success" aria-hidden="true" />
                                ) : (
                                    <XCircle className="h-8 w-8 text-destructive" aria-hidden="true" />
                                )}
                                <div className="min-w-0">
                                    <h2 className={cn('text-xl font-semibold', result.is_up ? 'text-success' : 'text-destructive')}>
                                        {result.is_up ? 'Up' : 'Down'}
                                    </h2>
                                    <p className="break-all text-sm text-muted-foreground">{result.url}</p>
                                </div>
                            </div>
                            {!result.is_up && result.message && <p className="mt-4 text-sm">{result.message}</p>}
                            <dl className="mt-6 grid gap-3 sm:grid-cols-3">
                                <Stat label="Status code" value={result.status_code !== null ? String(result.status_code) : '—'} />
                                <Stat label="Response time" value={`${result.response_ms} ms`} />
                                <Stat label="Redirects" value={String(result.redirects)} />
                            </dl>
                            {result.final_url && result.final_url !== result.url && (
                                <p className="mt-4 break-all text-sm text-muted-foreground">Final URL: {result.final_url}</p>
                            )}
                            <p className="mt-4 text-xs text-muted-foreground">Checked {new Date(result.checked_at).toLocaleString()}</p>
                        </section>
                    )}
                </div>

                <section className="mt-12 rounded-xl border border-border bg-muted/40 p-6">
                    <h2 className="text-lg font-semibold">Monitor your product around the clock</h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Listed your product here? Pro makers get checks every 5 minutes, email alerts when the site goes down, and a live
                        status badge on their listing.
                    </p>
                    <Link href="/owner/uptime" className="mt-4 inline-block text-sm font-medium text-primary hover:underline">
                        Set up uptime monitoring →
                    </Link>
                </section>
            </div>
        </PublicLayout>
    );
}
