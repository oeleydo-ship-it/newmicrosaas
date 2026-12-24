import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function Privacy() {
    return (
        <PublicLayout>
            <Head title="Privacy Policy: how we use your data" />
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <h1 className="text-3xl font-semibold tracking-tight">Privacy Policy</h1>
                <div className="mt-6 space-y-4 text-sm leading-relaxed text-muted-foreground">
                    <p>
                        We collect only the information required to operate your account, verify product ownership, and
                        prevent abuse. Your email address and account name are never shown publicly.
                    </p>
                    <p>
                        Product page views and outbound clicks are measured using daily-rotating cryptographic hashes —
                        raw IP addresses and personal identifiers are never stored in analytics tables, and raw events
                        are pruned automatically according to the platform retention policy.
                    </p>
                    <p>
                        You may set your profile to private at any time in Dashboard Settings, manage notification
                        emails per category, or delete your account permanently (which anonymizes your published reviews
                        and removes your profile, bookmarks, votes, and notifications).
                    </p>
                </div>
            </div>
        </PublicLayout>
    );
}
