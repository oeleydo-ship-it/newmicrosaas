import { Button } from '@/Components/ui/Button';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, useForm } from '@inertiajs/react';

const copy = {
    confirmed: { title: 'Subscription confirmed', body: 'Thanks. You are now subscribed to the newsletter.' },
    unsubscribed: { title: 'You have been unsubscribed', body: 'You will no longer receive our newsletter.' },
    confirm: { title: 'Confirm your subscription', body: 'Press the button to confirm your email address.' },
    unsubscribe: { title: 'Unsubscribe from the newsletter', body: 'Press the button to stop receiving our newsletter.' },
    invalid: {
        title: 'Link already used or invalid',
        body: 'This link has already been used, or it is no longer valid. If you were trying to confirm your subscription, you are probably already confirmed.',
    },
} as const;

export default function Status({ state, token }: { state: keyof typeof copy; token?: string }) {
    const c = copy[state] ?? copy.invalid;
    const { post, processing } = useForm({});
    const action = state === 'confirm' || state === 'unsubscribe' ? `/newsletter/${state}/${token}` : null;
    return (
        <PublicLayout>
            <Head title={c.title} />
            <div className="mx-auto max-w-xl px-4 py-24 text-center">
                <h1 className="text-2xl font-semibold">{c.title}</h1>
                <p className="mt-3 text-muted-foreground">{c.body}</p>
                {action && (
                    <form
                        className="mt-6"
                        onSubmit={(e) => {
                            e.preventDefault();
                            post(action);
                        }}
                    >
                        <Button type="submit" disabled={processing}>
                            {state === 'confirm' ? 'Confirm subscription' : 'Unsubscribe'}
                        </Button>
                    </form>
                )}
                <Button asChild variant={action ? 'ghost' : 'primary'} className="mt-4">
                    <Link href="/">Back to home</Link>
                </Button>
            </div>
        </PublicLayout>
    );
}
