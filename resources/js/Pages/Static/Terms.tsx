import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

export default function Terms() {
    return (
        <PublicLayout>
            <Head title="Terms of Service" />
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <h1 className="text-3xl font-semibold tracking-tight">Terms of Service</h1>
                <div className="mt-6 space-y-4 text-sm leading-relaxed text-muted-foreground">
                    <p>
                        By submitting products, posting reviews, voting, or participating in launches on AI SaaS
                        Directory, you agree to provide accurate information and respect community guidelines.
                    </p>
                    <p>
                        Product owners may not review their own products or manipulate rankings via automated or
                        coordinated voting. Flagged votes may be excluded from daily launch rankings and trending
                        scores.
                    </p>
                    <p>
                        Moderators reserve the right to reject submissions, hide abusive reviews or comments, and
                        enforce listing accuracy. Sponsored placements are always clearly labeled and kept separate from
                        organic rankings.
                    </p>
                </div>
            </div>
        </PublicLayout>
    );
}
