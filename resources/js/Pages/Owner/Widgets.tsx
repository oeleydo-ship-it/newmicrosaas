import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Label, NativeSelect } from '@/Components/ui/Input';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link } from '@inertiajs/react';
import { Check, Copy, Code2, Lock } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

interface ProductRow {
    id: number;
    name: string;
    slug: string;
    widget_types: string[];
    unbranded: boolean;
    script_url: string;
}

type WidgetType = 'badge' | 'card' | 'reviews';

const TYPE_INFO: Record<WidgetType, { label: string; description: string }> = {
    badge: { label: 'Badge', description: 'Compact "Featured on" badge with your upvotes and star rating.' },
    card: { label: 'Social proof card', description: 'Rating, upvotes, live uptime status and your best review.' },
    reviews: { label: 'Reviews wall', description: 'Up to three of your top reviews with rating and upvotes.' },
};

export default function Widgets({ products, all_types, billing_url }: { products: ProductRow[]; all_types: WidgetType[]; billing_url: string | null }) {
    const [productId, setProductId] = useState(products[0]?.id ?? 0);
    const product = products.find((p) => p.id === productId) ?? products[0];
    const [type, setType] = useState<WidgetType>('badge');
    const [theme, setTheme] = useState<'light' | 'dark'>('light');
    const [copied, setCopied] = useState(false);
    const preview = useRef<HTMLDivElement>(null);

    const allowed = (t: WidgetType) => product?.widget_types.includes(t) ?? false;

    const snippet = useMemo(
        () => (product ? `<script async src="${product.script_url}" data-type="${type}" data-theme="${theme}"></script>` : ''),
        [product, type, theme],
    );

    // Live preview: run the real embed script (served from this site, so the CSP allows it).
    useEffect(() => {
        const box = preview.current;
        if (!box || !product) return;
        box.replaceChildren();
        const s = document.createElement('script');
        s.async = true;
        s.src = product.script_url;
        s.dataset.type = type;
        s.dataset.theme = theme;
        box.appendChild(s);
    }, [product, type, theme]);

    const copy = async () => {
        await navigator.clipboard.writeText(snippet);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <OwnerLayout>
            <Head title="Website widget" />
            <div className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight">Social-proof widget</h1>
                <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                    Show your upvotes, rating, reviews and uptime on your own website. Paste one line of HTML where the widget should appear; it
                    updates automatically.
                </p>
            </div>

            {!product ? (
                <EmptyState
                    icon={<Code2 className="h-6 w-6" aria-hidden="true" />}
                    title="No published products yet"
                    description="The widget becomes available once one of your listings is published."
                />
            ) : (
                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <Card className="space-y-5 p-6">
                        {products.length > 1 && (
                            <div>
                                <Label htmlFor="widget-product">Product</Label>
                                <NativeSelect id="widget-product" value={String(product.id)} onChange={(e) => setProductId(Number(e.target.value))}>
                                    {products.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        )}

                        <fieldset>
                            <legend className="mb-2 text-sm font-medium">Style</legend>
                            <div className="space-y-2">
                                {all_types.map((t) => (
                                    <label
                                        key={t}
                                        className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 text-sm ${
                                            type === t ? 'border-primary bg-primary-soft' : 'border-border'
                                        } ${allowed(t) ? '' : 'cursor-not-allowed opacity-60'}`}
                                    >
                                        <input
                                            type="radio"
                                            name="widget-type"
                                            className="mt-1"
                                            checked={type === t}
                                            disabled={!allowed(t)}
                                            onChange={() => setType(t)}
                                        />
                                        <span>
                                            <span className="flex items-center gap-2 font-medium">
                                                {TYPE_INFO[t].label}
                                                {!allowed(t) && (
                                                    <Badge variant="outline">
                                                        <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                                                        Pro
                                                    </Badge>
                                                )}
                                            </span>
                                            <span className="text-muted-foreground">{TYPE_INFO[t].description}</span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {!all_types.every(allowed) && billing_url && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    <Link href={billing_url} className="font-medium text-primary hover:underline">
                                        Upgrade to Pro
                                    </Link>{' '}
                                    for the card and reviews styles, live uptime status and no &ldquo;Featured on&rdquo; credit.
                                </p>
                            )}
                        </fieldset>

                        <div>
                            <Label htmlFor="widget-theme">Theme</Label>
                            <NativeSelect id="widget-theme" value={theme} onChange={(e) => setTheme(e.target.value as 'light' | 'dark')}>
                                <option value="light">Light</option>
                                <option value="dark">Dark</option>
                            </NativeSelect>
                        </div>

                        <div>
                            <div className="mb-1.5 flex items-center justify-between">
                                <span className="text-sm font-medium">Embed code</span>
                                <Button type="button" size="sm" variant="secondary" onClick={copy}>
                                    {copied ? <Check className="mr-1 h-3.5 w-3.5" aria-hidden="true" /> : <Copy className="mr-1 h-3.5 w-3.5" aria-hidden="true" />}
                                    {copied ? 'Copied' : 'Copy'}
                                </Button>
                            </div>
                            <pre className="overflow-x-auto whitespace-pre-wrap break-all rounded-md border border-border bg-muted p-3 text-xs">
                                <code>{snippet}</code>
                            </pre>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Paste it into your site&apos;s HTML where the widget should show (Webflow: Embed element; WordPress: Custom HTML block;
                                Framer: Embed component). To place it elsewhere, add <code>data-target=&quot;#my-element&quot;</code>.
                            </p>
                        </div>
                    </Card>

                    <Card className="p-6">
                        <h2 className="mb-4 text-sm font-medium">Live preview</h2>
                        <div className={`flex min-h-40 items-center justify-center rounded-md border border-dashed p-6 ${theme === 'dark' ? 'bg-zinc-900' : 'bg-muted/40'}`}>
                            <div ref={preview} />
                        </div>
                    </Card>
                </div>
            )}
        </OwnerLayout>
    );
}
