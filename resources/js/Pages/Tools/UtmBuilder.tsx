import { Button } from '@/Components/ui/Button';
import { Input, Label } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { buildUtmUrl, copyText, UTM_FIELDS, UTM_REQUIRED, UtmField, UtmParams } from '@/lib/utm';
import { Head, Link } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useMemo, useState } from 'react';

const FIELD_INFO: Record<UtmField, { label: string; placeholder: string; hint: string }> = {
    utm_source: { label: 'Campaign source', placeholder: 'newsletter, google, x', hint: 'Where the traffic comes from.' },
    utm_medium: { label: 'Campaign medium', placeholder: 'email, cpc, social', hint: 'The marketing channel.' },
    utm_campaign: { label: 'Campaign name', placeholder: 'spring_launch', hint: 'The promotion or launch.' },
    utm_term: { label: 'Campaign term', placeholder: 'ai+notes', hint: 'Optional: paid search keyword.' },
    utm_content: { label: 'Campaign content', placeholder: 'header_link', hint: 'Optional: tells apart links or ads.' },
    utm_id: { label: 'Campaign ID', placeholder: 'abc123', hint: 'Optional: ID from your ads platform.' },
};

export default function UtmBuilder() {
    const [base, setBase] = useState('');
    const [params, setParams] = useState<UtmParams>({});
    const [copied, setCopied] = useState<'idle' | 'done' | 'failed'>('idle');

    const touched = base.trim() !== '' || Object.values(params).some((v) => (v ?? '').trim() !== '');
    const result = useMemo(() => buildUtmUrl(base, params), [base, params]);

    const update = (key: UtmField, value: string) => {
        setCopied('idle');
        setParams((p) => ({ ...p, [key]: value }));
    };

    const copy = async () => {
        if (!result.ok) return;
        setCopied((await copyText(result.url)) ? 'done' : 'failed');
    };

    return (
        <PublicLayout>
            <Head title="Free UTM Builder: campaign URL generator">
                <meta head-key="description"
                    name="description"
                    content="Build campaign URLs with UTM parameters in your browser. Keeps your existing query string and copies the link in one click."
                />
            </Head>
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <p className="text-sm font-medium text-primary">
                    <Link href="/tools" className="hover:underline">
                        Free tools
                    </Link>
                </p>
                <h1 className="mt-1 text-3xl font-semibold tracking-tight">UTM Campaign URL Builder</h1>
                <p className="mt-3 text-base text-muted-foreground">
                    Tag links so your analytics shows which campaign brought each visit. Everything runs in your browser: nothing is sent to us.
                </p>

                <form className="mt-8 space-y-5 rounded-xl border border-border bg-surface p-6" onSubmit={(e) => e.preventDefault()} noValidate>
                    <div>
                        <Label htmlFor="utm-base">Website URL</Label>
                        <Input
                            id="utm-base"
                            inputMode="url"
                            placeholder="https://example.com/pricing?plan=pro"
                            value={base}
                            maxLength={2048}
                            onChange={(e) => {
                                setCopied('idle');
                                setBase(e.target.value);
                            }}
                        />
                        <p className="mt-1 text-xs text-muted-foreground">Existing query parameters and #anchors are kept.</p>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {UTM_FIELDS.map((key) => {
                            const info = FIELD_INFO[key];
                            const required = UTM_REQUIRED.includes(key);
                            return (
                                <div key={key}>
                                    <Label htmlFor={key}>
                                        {info.label} {required ? <span className="text-destructive">*</span> : null}
                                        <code className="ml-1 text-[11px] font-normal text-muted-foreground">{key}</code>
                                    </Label>
                                    <Input
                                        id={key}
                                        placeholder={info.placeholder}
                                        value={params[key] ?? ''}
                                        maxLength={200}
                                        required={required}
                                        onChange={(e) => update(key, e.target.value)}
                                    />
                                    <p className="mt-1 text-xs text-muted-foreground">{info.hint}</p>
                                </div>
                            );
                        })}
                    </div>
                </form>

                <section className="mt-6 rounded-xl border border-border bg-surface p-6" aria-live="polite">
                    <h2 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">Your campaign URL</h2>
                    {!touched ? (
                        <p className="mt-3 text-sm text-muted-foreground">Fill in the URL, source, medium and campaign name.</p>
                    ) : result.ok ? (
                        <>
                            <output htmlFor="utm-base" data-testid="utm-output" className="mt-3 block break-all rounded-lg bg-muted px-3 py-2.5 font-mono text-sm">
                                {result.url}
                            </output>
                            {result.replaced.length > 0 && (
                                <p className="mt-2 text-xs text-warning">Replaced existing {result.replaced.join(', ')} in the URL.</p>
                            )}
                            <div className="mt-3 flex items-center gap-3">
                                <Button type="button" onClick={copy}>
                                    {copied === 'done' ? <Check className="mr-1.5 h-4 w-4" aria-hidden="true" /> : <Copy className="mr-1.5 h-4 w-4" aria-hidden="true" />}
                                    {copied === 'done' ? 'Copied' : 'Copy URL'}
                                </Button>
                                {copied === 'failed' && <span className="text-xs text-destructive">Copy failed: select the URL and copy it manually.</span>}
                            </div>
                        </>
                    ) : (
                        <p className="mt-3 text-sm text-destructive">{result.error}</p>
                    )}
                </section>

                <p className="mt-6 text-xs text-muted-foreground">
                    Tip: use lowercase and underscores consistently. Analytics tools treat "Email" and "email" as different sources.
                </p>
            </div>
        </PublicLayout>
    );
}
