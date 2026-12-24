import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

export default function About() {
    return (
        <PublicLayout>
            <Head title="About: AI &amp; SaaS product directory" />
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <h1 className="text-3xl font-semibold tracking-tight">About AI SaaS Directory</h1>
                <div className="mt-6 space-y-4 text-base leading-relaxed text-muted-foreground">
                    <p>
                        AI SaaS Directory is a curated discovery, launch, and comparison platform for AI and SaaS
                        products. Every listing is extracted securely, reviewed by moderators, and ranked transparently
                        using community votes and Bayesian-weighted ratings.
                    </p>
                    <p>
                        Makers can verify domain ownership to respond to community reviews, schedule daily launches,
                        publish product updates, and view privacy-preserving product analytics without third-party
                        tracking scripts.
                    </p>
                </div>
                <div className="mt-8 flex flex-wrap gap-3">
                    <Button asChild>
                        <Link href="/products">Browse products</Link>
                    </Button>
                    <Button asChild variant="secondary">
                        <Link href="/submit">Submit a product</Link>
                    </Button>
                </div>
            </div>
        </PublicLayout>
    );
}
