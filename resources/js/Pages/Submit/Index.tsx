import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, useEffect, useState } from 'react';

interface DuplicatePayload {
    published: boolean;
    message: string;
    product: { name: string; slug: string; url: string } | null;
    actions: { request_ownership: string | null; suggest_edit: string | null };
}

type Mode = 'guest' | 'unverified' | 'forbidden' | 'ready';

interface AnalyzeResult {
    status: 'ok' | 'duplicate';
    normalized_url: string;
    message?: string;
    login_url?: string;
    register_url?: string;
    duplicate?: DuplicatePayload;
}

function xsrfToken(): string {
    const m = typeof document === 'undefined' ? null : document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

function clientCheck(url: string): string | null {
    const v = url.trim();
    if (v === '') return 'Enter your website URL.';
    if (v.length > 2048) return "That doesn't look like a valid public website address.";
    if (!/^https?:\/\/\S+$/i.test(v)) return 'Start the address with https:// (for example https://example.com).';
    return null;
}

function DuplicateCard({ duplicate }: { duplicate: DuplicatePayload }) {
    return (
        <Card className="mt-6" role="status">
            <CardHeader>
                <div className="flex items-center gap-2">
                    <CardTitle>{duplicate.published ? 'Already listed' : 'Not available right now'}</CardTitle>
                    <Badge variant={duplicate.published ? 'success' : 'warning'}>{duplicate.published ? 'Listed' : 'In review'}</Badge>
                </div>
                <CardDescription>{duplicate.message}</CardDescription>
            </CardHeader>
            {duplicate.product && (
                <CardContent className="flex flex-wrap gap-2">
                    <Button asChild variant="secondary" size="sm">
                        <Link href={duplicate.product.url}>View {duplicate.product.name}</Link>
                    </Button>
                    {duplicate.actions.request_ownership && (
                        <Button asChild variant="ghost" size="sm">
                            <Link href={duplicate.actions.request_ownership}>Request ownership</Link>
                        </Button>
                    )}
                    {duplicate.actions.suggest_edit && (
                        <Button asChild variant="ghost" size="sm">
                            <Link href={duplicate.actions.suggest_edit}>Suggest an edit</Link>
                        </Button>
                    )}
                </CardContent>
            )}
        </Card>
    );
}

export default function SubmitIndex({ mode, duplicate, example }: { mode: Mode; duplicate?: DuplicatePayload | null; example: string }) {
    const form = useForm({ url: '' });
    const [localError, setLocalError] = useState<string | null>(null);
    const [analyzing, setAnalyzing] = useState(false);
    const [analysis, setAnalysis] = useState<AnalyzeResult | null>(null);
    const [analyzeError, setAnalyzeError] = useState<string | null>(null);

    const [rateLimited, setRateLimited] = useState<string | null>(null);

    // A throttled POST /submit (429) is not an Inertia response: show it inline instead of Inertia's error modal.
    useEffect(
        () =>
            router.on('invalid', (event) => {
                if (event.detail.response.status === 429) {
                    event.preventDefault();
                    setRateLimited('You are submitting too quickly. Please wait a while and try again.');
                }
            }),
        [],
    );

    const processing = form.processing || analyzing;
    const error = localError ?? form.errors.url ?? analyzeError ?? rateLimited;
    const shownDuplicate = analysis?.status === 'duplicate' ? (analysis.duplicate ?? null) : (duplicate ?? null);

    const onSubmit = async (e: FormEvent) => {
        e.preventDefault();
        setAnalysis(null);
        setAnalyzeError(null);
        setRateLimited(null);
        const problem = clientCheck(form.data.url);
        setLocalError(problem);
        if (problem) return;

        if (mode === 'ready') {
            form.post('/submit');
            return;
        }

        // Guests (and users who cannot submit yet) only get a preview: normalization and duplicate check.
        setAnalyzing(true);
        try {
            const res = await fetch('/submit/analyze', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                credentials: 'same-origin',
                body: JSON.stringify({ url: form.data.url.trim() }),
            });
            const body = await res.json().catch(() => ({}));
            if (res.ok) setAnalysis(body as AnalyzeResult);
            else if (res.status === 429) setAnalyzeError('Too many attempts. Please try again later, or log in to continue.');
            else if (res.status === 422 && body.errors?.url?.[0]) setAnalyzeError(body.errors.url[0]);
            else setAnalyzeError('Something went wrong. Please try again.');
        } catch {
            setAnalyzeError('Network error. Please try again.');
        } finally {
            setAnalyzing(false);
        }
    };

    const onManualSubmit = () => {
        setAnalysis(null);
        setAnalyzeError(null);
        setRateLimited(null);
        const problem = clientCheck(form.data.url);
        setLocalError(problem);
        if (problem) return;
        form.post('/submit/manual');
    };

    return (
        <PublicLayout>
            <Head title="Submit your product" />
            <div className="mx-auto max-w-2xl px-4 py-16">
                <h1 className="text-3xl font-semibold tracking-tight">Submit your product</h1>
                <p className="mt-2 text-muted-foreground">Paste your website address and we will analyze it and prepare a listing draft for you to review.</p>

                {mode === 'unverified' && (
                    <p className="mt-6 rounded-md border border-border bg-muted p-3 text-sm" role="status">
                        Verify your email address to submit a product.{' '}
                        <Link href="/verify-email" className="font-medium underline">
                            Verify email
                        </Link>
                    </p>
                )}
                {mode === 'forbidden' && (
                    <p className="mt-6 rounded-md border border-border bg-muted p-3 text-sm" role="status">
                        Your account is not allowed to submit products.
                    </p>
                )}

                <form onSubmit={onSubmit} noValidate className="mt-8">
                    <Label htmlFor="submit-url">Enter your website URL</Label>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Input
                            id="submit-url"
                            name="url"
                            type="url"
                            inputMode="url"
                            autoComplete="url"
                            placeholder={example}
                            value={form.data.url}
                            onChange={(e) => form.setData('url', e.target.value)}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={error ? 'submit-url-help submit-url-error' : 'submit-url-help'}
                            maxLength={2048}
                            required
                        />
                        <Button type="submit" disabled={processing || mode === 'forbidden'}>
                            {processing ? 'Analyzing...' : 'Analyze Website'}
                        </Button>
                        {mode === 'ready' && (
                            <Button type="button" variant="secondary" disabled={processing} onClick={onManualSubmit}>
                                Enter manually
                            </Button>
                        )}
                    </div>
                    <p id="submit-url-help" className="mt-2 text-sm text-muted-foreground">
                        Use the public address of your product, for example {example}.
                    </p>
                    <div aria-live="polite">
                        {error && (
                            <p id="submit-url-error" className="mt-2 text-sm text-destructive">
                                {error}
                            </p>
                        )}
                    </div>
                </form>

                {analysis?.status === 'ok' && (
                    <Card className="mt-6" role="status">
                        <CardHeader>
                            <CardTitle>Ready to analyze</CardTitle>
                            <CardDescription>{analysis.message}</CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-2">
                            {analysis.login_url && (
                                <Button asChild size="sm">
                                    <Link href={analysis.login_url}>Log in</Link>
                                </Button>
                            )}
                            {analysis.register_url && (
                                <Button asChild variant="secondary" size="sm">
                                    <Link href={analysis.register_url}>Create an account</Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                {shownDuplicate && <DuplicateCard duplicate={shownDuplicate} />}
            </div>
        </PublicLayout>
    );
}
