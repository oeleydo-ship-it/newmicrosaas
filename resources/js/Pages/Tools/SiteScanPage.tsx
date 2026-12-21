import { formatDateTime } from '@/lib/format';
import Breadcrumbs from '@/Components/seo/Breadcrumbs';
import { SeoReport, SeoReportView } from '@/Components/tools/SeoReportView';
import PublicLayout from '@/Layouts/PublicLayout';
import { pathOf } from '@/lib/urlPath';
import { Head, Link } from '@inertiajs/react';

interface Props {
    scan: { id: string; host: string };
    report: SeoReport;
    linked_from: string[];
    checked_at: string;
}

export default function SiteScanPage({ scan, report, linked_from, checked_at }: Props) {
    const path = pathOf(report.url);

    return (
        <PublicLayout>
            <Head title={`Page report: ${scan.host}${path}`} />
            <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <Breadcrumbs
                    items={[
                        { name: 'Site Scan', url: '/tools/site-scan' },
                        { name: scan.host, url: `/tools/site-scan/${scan.id}` },
                        { name: path, url: report.url },
                    ]}
                    className="mb-4"
                />
                <h1 className="break-all text-2xl font-semibold tracking-tight">{path === '/' ? scan.host : path}</h1>
                <p className="mb-8 mt-1 text-sm text-muted-foreground">
                    Checked {formatDateTime(checked_at)} ·{' '}
                    <a href={report.url} target="_blank" rel="nofollow noopener noreferrer" className="font-medium text-primary hover:underline">
                        Open the page
                    </a>
                </p>

                <SeoReportView report={report} />

                <section className="mt-6 rounded-xl border border-border bg-surface p-6">
                    <h2 className="text-lg font-semibold">Linked from</h2>
                    {linked_from.length === 0 ? (
                        <p className="mt-2 text-sm text-muted-foreground">None of the pages we scanned link here.</p>
                    ) : (
                        <ul className="mt-2 space-y-1 text-sm text-muted-foreground">
                            {linked_from.map((url) => (
                                <li key={url} className="break-all">
                                    {pathOf(url)}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <Link href={`/tools/site-scan/${scan.id}`} className="mt-6 inline-block text-sm font-medium text-primary hover:underline">
                    ← Back to the site report
                </Link>
            </div>
        </PublicLayout>
    );
}
