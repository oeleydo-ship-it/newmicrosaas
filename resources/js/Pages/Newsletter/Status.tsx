import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

const copy = {
    confirmed: { title: 'Subscription confirmed', body: 'Thanks. You are now subscribed to the newsletter.' },
    unsubscribed: { title: 'You have been unsubscribed', body: 'You will no longer receive our newsletter.' },
    invalid: {
        title: 'Link already used or invalid',
        body: 'This link has already been used, or it is no longer valid. If you were trying to confirm your subscription, you are probably already confirmed.',
    },
} as const;

export default function Status({ state }: { state: keyof typeof copy }) {
    const c = copy[state] ?? copy.invalid;
    return (
        <PublicLayout>
            <Head title={c.title} />
            <div className="mx-auto max-w-xl px-4 py-24 text-center">
                <h1 className="text-2xl font-semibold">{c.title}</h1>
                <p className="mt-3 text-muted-foreground">{c.body}</p>
                <Button asChild className="mt-6">
                    <Link href="/">Back to home</Link>
                </Button>
            </div>
        </PublicLayout>
    );
}
