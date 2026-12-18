import { Button } from '@/Components/ui/Button';
import { Input } from '@/Components/ui/Input';
import { FormEvent, useState } from 'react';

interface Props {
    label: string;
    cta: string;
    busy: boolean;
    error: string | null;
    initial?: string;
    onSubmit: (url: string) => void;
}

export function UrlForm({ label, cta, busy, error, initial = '', onSubmit }: Props) {
    const [url, setUrl] = useState(initial);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (url.trim() !== '') onSubmit(url.trim());
    };

    return (
        <form onSubmit={submit} className="w-full" noValidate>
            <label htmlFor="tool-url" className="sr-only">
                {label}
            </label>
            <div className="flex flex-col gap-2 sm:flex-row">
                <Input
                    id="tool-url"
                    type="text"
                    inputMode="url"
                    autoComplete="url"
                    placeholder="example.com"
                    value={url}
                    maxLength={2048}
                    onChange={(e) => setUrl(e.target.value)}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? 'tool-url-error' : undefined}
                    className="h-12 text-base"
                />
                <Button type="submit" disabled={busy || url.trim() === ''} className="h-12 px-6 sm:shrink-0">
                    {busy ? 'Checking…' : cta}
                </Button>
            </div>
            {error && (
                <p id="tool-url-error" role="alert" className="mt-2 text-sm text-destructive">
                    {error}
                </p>
            )}
        </form>
    );
}
