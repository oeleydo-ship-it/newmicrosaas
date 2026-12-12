import { Button } from '@/Components/ui/Button';
import { Input, Label } from '@/Components/ui/Input';
import { FormEvent, useState } from 'react';

const topics = [
    { value: 'weekly_trending', label: 'Weekly trending' },
    { value: 'new_launches', label: 'New launches' },
    { value: 'popular_tools', label: 'Popular tools' },
    { value: 'category', label: 'Category updates' },
];

function xsrfToken(): string {
    const m = typeof document === 'undefined' ? null : document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export function NewsletterForm() {
    const [email, setEmail] = useState('');
    const [selected, setSelected] = useState<string[]>(['weekly_trending']);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [success, setSuccess] = useState<string | null>(null);

    const toggle = (value: string) => setSelected((cur) => (cur.includes(value) ? cur.filter((t) => t !== value) : [...cur, value]));

    // Plain fetch (JSON) so 422/429 become inline messages instead of Inertia's error modal.
    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setProcessing(true);
        setError(null);
        setSuccess(null);
        try {
            const res = await fetch('/newsletter', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                credentials: 'same-origin',
                body: JSON.stringify({ email, topics: selected }),
            });
            const body = await res.json().catch(() => ({}));
            if (res.ok) {
                setSuccess(body.message ?? 'Check your inbox to confirm your subscription.');
                setEmail('');
            } else if (res.status === 429) {
                setError('Too many attempts. Please wait a minute and try again.');
            } else if (res.status === 422 && body.errors) {
                setError(Object.values<string[]>(body.errors)[0]?.[0] ?? 'Please check your details and try again.');
            } else {
                setError('Something went wrong. Please try again.');
            }
        } catch {
            setError('Network error. Please try again.');
        } finally {
            setProcessing(false);
        }
    };

    return (
        <form onSubmit={submit} className="mx-auto max-w-xl" noValidate>
            <div className="flex flex-col gap-2 sm:flex-row">
                <div className="flex-1">
                    <Label htmlFor="newsletter-email" className="sr-only">
                        Email address
                    </Label>
                    <Input
                        id="newsletter-email"
                        type="email"
                        autoComplete="email"
                        placeholder="you@example.com"
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={error ? 'newsletter-error' : undefined}
                        required
                    />
                </div>
                <Button type="submit" disabled={processing}>
                    {processing ? 'Subscribing...' : 'Subscribe'}
                </Button>
            </div>
            <fieldset className="mt-3 flex flex-wrap justify-center gap-x-4 gap-y-1">
                <legend className="sr-only">Topics</legend>
                {topics.map((t) => (
                    <label key={t.value} className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                        <input type="checkbox" checked={selected.includes(t.value)} onChange={() => toggle(t.value)} />
                        {t.label}
                    </label>
                ))}
            </fieldset>
            <div aria-live="polite" className="mt-3 text-center text-sm">
                {error && (
                    <p id="newsletter-error" className="text-destructive">
                        {error}
                    </p>
                )}
                {success && <p className="text-success">{success}</p>}
            </div>
        </form>
    );
}
