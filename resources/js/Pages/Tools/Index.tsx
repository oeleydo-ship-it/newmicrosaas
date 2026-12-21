import PublicLayout from '@/Layouts/PublicLayout';
import { freeTools } from '@/lib/toolsApi';
import { Head, Link } from '@inertiajs/react';
import { Activity, ArrowRight, Contrast, Link2, Radar, SearchCheck } from 'lucide-react';

const icons = { 'uptime-checker': Activity, 'seo-checker': SearchCheck, 'site-scan': Radar, 'utm-builder': Link2, 'contrast-checker': Contrast } as const;

export default function ToolsIndex() {
    return (
        <PublicLayout>
            <Head title="Free website tools">
                <meta head-key="description" name="description" content="Free tools for makers: uptime and SEO checks, a whole-site scan, a UTM campaign URL builder and a WCAG colour contrast checker." />
            </Head>
            <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
                <h1 className="text-3xl font-semibold tracking-tight">Free website tools</h1>
                <p className="mt-3 max-w-2xl text-base text-muted-foreground">
                    Quick checks for founders and makers. Most need no sign-up.
                </p>
                <div className="mt-8 grid gap-4 sm:grid-cols-2">
                    {freeTools.map((tool) => {
                        const Icon = icons[tool.slug];
                        return (
                            <Link
                                key={tool.slug}
                                href={tool.href}
                                className="group rounded-xl border border-border bg-surface p-6 transition-colors hover:border-primary/50 hover:bg-muted/40"
                            >
                                <Icon className="h-6 w-6 text-primary" aria-hidden="true" />
                                <h2 className="mt-4 text-lg font-semibold">{tool.name}</h2>
                                <p className="mt-1.5 text-sm text-muted-foreground">{tool.description}</p>
                                <span className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary">
                                    Open tool <ArrowRight className="h-4 w-4 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </PublicLayout>
    );
}
