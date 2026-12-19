import { Button } from '@/Components/ui/Button';
import { Input, Label } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { contrastRatio, formatRatio, parseColor, toHex, wcagResults } from '@/lib/contrast';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight, CheckCircle2, XCircle } from 'lucide-react';
import { useState } from 'react';

function ColorField({ id, label, value, onChange }: { id: string; label: string; value: string; onChange: (v: string) => void }) {
    const parsed = parseColor(value);
    return (
        <div>
            <Label htmlFor={id}>{label}</Label>
            <div className="mt-1 flex gap-2">
                <input
                    type="color"
                    aria-label={`${label} picker`}
                    value={parsed ? toHex(parsed) : '#000000'}
                    onChange={(e) => onChange(e.target.value)}
                    className="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-border bg-surface p-1"
                />
                <Input
                    id={id}
                    value={value}
                    maxLength={32}
                    spellCheck={false}
                    onChange={(e) => onChange(e.target.value)}
                    aria-invalid={parsed ? undefined : true}
                    aria-describedby={parsed ? undefined : `${id}-error`}
                    className="font-mono"
                />
            </div>
            {!parsed && (
                <p id={`${id}-error`} className="mt-1 text-xs text-destructive">
                    Use a hex colour like #1a2b3c or #abc, or rgb(26, 43, 60).
                </p>
            )}
        </div>
    );
}

function Result({ label, pass, detail }: { label: string; pass: boolean; detail: string }) {
    return (
        <li className="flex items-start gap-3 px-5 py-3.5">
            {pass ? (
                <CheckCircle2 className="h-5 w-5 shrink-0 text-success" aria-hidden="true" />
            ) : (
                <XCircle className="h-5 w-5 shrink-0 text-destructive" aria-hidden="true" />
            )}
            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">
                    {label}: <span className={pass ? 'text-success' : 'text-destructive'}>{pass ? 'Pass' : 'Fail'}</span>
                </p>
                <p className="text-xs text-muted-foreground">{detail}</p>
            </div>
        </li>
    );
}

export default function ContrastChecker() {
    const [fg, setFg] = useState('#1f2937');
    const [bg, setBg] = useState('#ffffff');
    const fgRgb = parseColor(fg);
    const bgRgb = parseColor(bg);
    const ratio = fgRgb && bgRgb ? contrastRatio(fgRgb, bgRgb) : null;
    const r = ratio !== null ? wcagResults(ratio) : null;

    return (
        <PublicLayout>
            <Head title="Free WCAG Color Contrast Checker">
                <meta head-key="description"
                    name="description"
                    content="Check the contrast ratio between text and background colours against WCAG AA and AAA, right in your browser."
                />
            </Head>
            <div className="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:px-8">
                <p className="text-sm font-medium text-primary">
                    <Link href="/tools" className="hover:underline">
                        Free tools
                    </Link>
                </p>
                <h1 className="mt-1 text-3xl font-semibold tracking-tight">Color Contrast Checker</h1>
                <p className="mt-3 text-base text-muted-foreground">
                    Test text and background colours against WCAG 2 contrast requirements. Runs in your browser.
                </p>

                <div className="mt-8 grid items-end gap-4 rounded-xl border border-border bg-surface p-6 sm:grid-cols-[1fr_auto_1fr]">
                    <ColorField id="contrast-fg" label="Text colour" value={fg} onChange={setFg} />
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => {
                            setFg(bg);
                            setBg(fg);
                        }}
                        aria-label="Swap text and background colours"
                        className="justify-self-center"
                    >
                        <ArrowLeftRight className="h-4 w-4" aria-hidden="true" />
                    </Button>
                    <ColorField id="contrast-bg" label="Background colour" value={bg} onChange={setBg} />
                </div>

                <div aria-live="polite">
                    {ratio !== null && r && fgRgb && bgRgb ? (
                        <div className="mt-6 grid gap-6 md:grid-cols-[1fr_1.2fr]">
                            <section className="rounded-xl border border-border p-6" style={{ backgroundColor: toHex(bgRgb), color: toHex(fgRgb) }}>
                                <p className="text-sm">Normal text sample: the quick brown fox jumps over the lazy dog.</p>
                                <p className="mt-3 text-2xl font-semibold">Large text sample</p>
                                <p className="mt-6 text-5xl font-bold tabular-nums" data-testid="contrast-ratio">
                                    {formatRatio(ratio)}
                                </p>
                            </section>
                            <section className="rounded-xl border border-border bg-surface">
                                <h2 className="border-b border-border px-5 py-3.5 text-sm font-semibold">WCAG 2 results</h2>
                                <ul className="divide-y divide-border">
                                    <Result label="AA normal text" pass={r.aaNormal} detail="Needs 4.5:1 (SC 1.4.3)." />
                                    <Result label="AA large text" pass={r.aaLarge} detail="Needs 3:1 for 24px, or 18.66px bold, and larger." />
                                    <Result label="AAA normal text" pass={r.aaaNormal} detail="Needs 7:1 (SC 1.4.6)." />
                                    <Result label="AAA large text" pass={r.aaaLarge} detail="Needs 4.5:1." />
                                    <Result label="UI components & graphics" pass={r.uiComponents} detail="Needs 3:1 for icons, borders and focus rings (SC 1.4.11)." />
                                </ul>
                            </section>
                        </div>
                    ) : (
                        <p className={cn('mt-6 text-sm text-muted-foreground')}>Enter two valid colours to see the contrast ratio.</p>
                    )}
                </div>

                <p className="mt-6 text-xs text-muted-foreground">
                    Ratios use the WCAG 2.x relative-luminance formula and are shown truncated to two decimals, so 4.499:1 is not reported as passing
                    4.5:1. Transparent colours, gradients, images behind text and font rendering are not taken into account.
                </p>
            </div>
        </PublicLayout>
    );
}
