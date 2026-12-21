import { SocialCard, SocialPreview } from '@/Components/tools/SocialPreview';
import { cn } from '@/lib/utils';
import { AlertTriangle, CheckCircle2, Code2, XCircle } from 'lucide-react';
import { useState } from 'react';

export type SeoStatus = 'pass' | 'warn' | 'fail';

export interface SeoCheck {
    id: string;
    group?: string;
    label: string;
    status: SeoStatus;
    detail: string;
}

export interface SeoReport {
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
        html_kb?: number;
    };
    checks: SeoCheck[];
    social?: SocialCard;
    rendering?: { level: 'none' | 'possible' | 'likely' | 'rendered'; words: number; signals: string[]; message: string | null };
    checked_at?: string;
    /** Set when a second audit in a real browser is on its way. */
    rendered_key?: string;
}

const statusIcon: Record<SeoStatus, JSX.Element> = {
    pass: <CheckCircle2 className="h-5 w-5 shrink-0 text-success" aria-label="Passed" />,
    warn: <AlertTriangle className="h-5 w-5 shrink-0 text-warning" aria-label="Warning" />,
    fail: <XCircle className="h-5 w-5 shrink-0 text-destructive" aria-label="Failed" />,
};

const order: Record<SeoStatus, number> = { fail: 0, warn: 1, pass: 2 };
const groupOrder = ['Indexing', 'Content', 'Performance', 'Sharing and rich results', 'Technical'];

export function scoreTone(score: number) {
    if (score >= 80) return { text: 'text-success', label: 'Good' };
    if (score >= 50) return { text: 'text-warning', label: 'Needs work' };
    return { text: 'text-destructive', label: 'Poor' };
}

const renderingTitle = { likely: 'Likely rendered with JavaScript (uncertain)', possible: 'Possibly rendered with JavaScript (uncertain)', rendered: 'Checked in a real browser' };

/** One page's SEO report: score, search and social previews, and the checks by section. */
export function SeoReportView({ report }: { report: SeoReport }) {
    const [onlyProblems, setOnlyProblems] = useState(false);
    const count = (s: SeoStatus) => report.checks.filter((c) => c.status === s).length;
    const tone = scoreTone(report.score);
    const visible = report.checks.filter((c) => !onlyProblems || c.status !== 'pass');
    const groups = groupOrder
        .map((name) => ({
            name,
            checks: visible.filter((c) => (c.group ?? 'Technical') === name).sort((a, b) => order[a.status] - order[b.status]),
        }))
        .filter((g) => g.checks.length > 0);
    const rendering = report.rendering;

    return (
        <div className="space-y-6">
            <section aria-label="Score" className="flex flex-col gap-6 rounded-xl border border-border bg-surface p-6 sm:flex-row sm:items-center">
                <div className="text-center sm:w-40">
                    <p className={cn('text-5xl font-bold tabular-nums', tone.text)}>{report.score}</p>
                    <p className="mt-1 text-sm text-muted-foreground">/ 100 · {tone.label}</p>
                </div>
                <div className="min-w-0 flex-1">
                    <p className="break-all text-sm text-muted-foreground">{report.url}</p>
                    <p className="mt-2 text-sm">
                        <span className="font-medium text-success">{count('pass')} passed</span> ·{' '}
                        <span className="font-medium text-warning">{count('warn')} warnings</span> ·{' '}
                        <span className="font-medium text-destructive">{count('fail')} failed</span>
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        HTTP {report.summary.status_code} · {report.response_ms} ms · {report.summary.words} words · {report.summary.images} images
                        {report.summary.html_kb !== undefined && ` · ${report.summary.html_kb} KB of HTML`}
                    </p>
                </div>
            </section>

            <section className="rounded-xl border border-border bg-surface p-6">
                <h2 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">Search result preview</h2>
                <div className="mt-3 max-w-xl">
                    <p className="truncate text-xs text-muted-foreground">{report.url}</p>
                    <p className="mt-0.5 line-clamp-1 text-lg text-[#1a0dab] dark:text-[#8ab4f8]">{report.summary.title ?? 'No title tag'}</p>
                    <p className="mt-0.5 line-clamp-2 text-sm text-muted-foreground">
                        {report.summary.description ?? 'No meta description: search engines will pick a snippet from the page.'}
                    </p>
                </div>
            </section>

            {report.social && <SocialPreview card={report.social} />}

            {rendering && rendering.level !== 'none' && rendering.message && (
                <section
                    role="note"
                    aria-label="JavaScript rendering notice"
                    className={cn(
                        'flex gap-3 rounded-xl border p-5',
                        rendering.level === 'rendered' ? 'border-border bg-muted/40' : 'border-warning/40 bg-warning/10',
                    )}
                >
                    <Code2 className={cn('mt-0.5 h-5 w-5 shrink-0', rendering.level === 'rendered' ? 'text-primary' : 'text-warning')} aria-hidden="true" />
                    <div>
                        <p className="font-medium">{renderingTitle[rendering.level]}</p>
                        <p className="mt-1 text-sm text-muted-foreground">{rendering.message}</p>
                    </div>
                </section>
            )}

            <section className="rounded-xl border border-border bg-surface">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-6 py-4">
                    <h2 className="text-lg font-semibold">Checks</h2>
                    <label className="flex cursor-pointer items-center gap-2 text-sm text-muted-foreground">
                        <input
                            type="checkbox"
                            checked={onlyProblems}
                            onChange={(e) => setOnlyProblems(e.target.checked)}
                            className="h-4 w-4 rounded border-border text-primary focus:ring-primary"
                        />
                        Only show problems
                    </label>
                </div>
                {groups.length === 0 && <p className="px-6 py-6 text-sm text-muted-foreground">Every check passed.</p>}
                {groups.map((g) => (
                    <div key={g.name} className="border-b border-border last:border-b-0">
                        <h3 className="bg-muted/40 px-6 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{g.name}</h3>
                        <ul className="divide-y divide-border">
                            {g.checks.map((c) => (
                                <li key={c.id} className="flex gap-3 px-6 py-4">
                                    {statusIcon[c.status]}
                                    <div className="min-w-0">
                                        <p className="font-medium">{c.label}</p>
                                        <p className="mt-0.5 break-words text-sm text-muted-foreground">{c.detail}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </section>
        </div>
    );
}
