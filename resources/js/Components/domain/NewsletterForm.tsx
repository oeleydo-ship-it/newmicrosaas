import { Button } from '@/Components/ui/Button';
import { Input, Label } from '@/Components/ui/Input';
import { PageProps } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { FormEvent } from 'react';

const topics = [
    { value: 'weekly_trending', label: 'Weekly trending' },
    { value: 'new_launches', label: 'New launches' },
    { value: 'popular_tools', label: 'Popular tools' },
    { value: 'category', label: 'Category updates' },
];

export function NewsletterForm() {
    const flash = usePage<PageProps>().props.flash;
    const { data, setData, post, processing, errors, reset } = useForm<{ email: string; topics: string[] }>({
        email: '',
        topics: ['weekly_trending'],
    });

    const toggle = (value: string) =>
        setData('topics', data.topics.includes(value) ? data.topics.filter((t) => t !== value) : [...data.topics, value]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/newsletter', { preserveScroll: true, onSuccess: () => reset('email') });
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
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={errors.email ? true : undefined}
                        aria-describedby={errors.email ? 'newsletter-error' : undefined}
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
                        <input type="checkbox" checked={data.topics.includes(t.value)} onChange={() => toggle(t.value)} />
                        {t.label}
                    </label>
                ))}
            </fieldset>
            <div aria-live="polite" className="mt-3 text-center text-sm">
                {errors.email && (
                    <p id="newsletter-error" className="text-destructive">
                        {errors.email}
                    </p>
                )}
                {flash?.newsletter && <p className="text-success">{flash.newsletter}</p>}
            </div>
        </form>
    );
}
