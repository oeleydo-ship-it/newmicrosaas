import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { planRows, SLOT_LABELS, type PlanFeatureSet } from '@/lib/billing';
import { Head, Link, usePage } from '@inertiajs/react';
import { Check, Megaphone, Minus } from 'lucide-react';

interface PlanCard {
    key: string;
    name: string;
    tagline: string | null;
    amount_minor: number;
    amount_formatted: string;
    interval: string | null;
    duration_days: number | null;
    slot: string | null;
    popular: boolean;
    features?: PlanFeatureSet;
}

interface Props {
    plans: PlanCard[];
    sponsored: PlanCard[];
    feature_catalog: Record<string, { label: string; description: string; group: string }>;
    monetization_enabled: boolean;
}

export default function Pricing({ plans, sponsored, feature_catalog, monetization_enabled }: Props) {
    const signedIn = !!(usePage().props as { auth?: { user?: unknown } }).auth?.user;
    const catalogCount = Object.keys(feature_catalog).length;
    const planHref = signedIn ? '/dashboard/billing' : '/register';
    const sponsorHref = signedIn ? '/owner/billing' : '/register';

    return (
        <PublicLayout>
            <Head title="Pricing: plans for product makers">
                <meta
                    head-key="description"
                    name="description"
                    content="Plans for product makers: live social proof popups, uptime monitoring, SEO audits and sponsored placements."
                />
            </Head>

            <div className="mx-auto w-full max-w-[1200px] px-4 py-12 sm:px-6 lg:px-8">
                <header className="mx-auto max-w-2xl text-center">
                    <p className="text-sm font-semibold text-primary">Pricing</p>
                    <h1 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Grow your product with social proof</h1>
                    <p className="mt-3 text-muted-foreground">
                        Listing your product is free. Upgrade for live social proof popups on your own website, uptime monitoring and
                        automatic SEO audits, or sponsor a spot to reach every visitor.
                    </p>
                    {!monetization_enabled && (
                        <p className="mt-4 inline-block rounded-full bg-success/10 px-3 py-1 text-sm text-success">
                            Every feature is free while we are in early access.
                        </p>
                    )}
                </header>

                <section aria-labelledby="plans-heading" className="mt-10">
                    <h2 id="plans-heading" className="sr-only">
                        Plans for makers
                    </h2>
                    <div className={`grid gap-5 sm:grid-cols-2 ${plans.length >= 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>
                        {plans.map((plan) => (
                            <Card
                                key={plan.key}
                                className={`relative flex flex-col p-6 ${plan.popular ? 'border-primary shadow-md ring-1 ring-primary' : ''}`}
                            >
                                {plan.popular && (
                                    <Badge variant="primary" className="absolute -top-2.5 left-6">
                                        Most popular
                                    </Badge>
                                )}
                                <h3 className="text-lg font-semibold">{plan.name}</h3>
                                {plan.tagline && <p className="mt-1 min-h-[2.5rem] text-sm text-muted-foreground">{plan.tagline}</p>}
                                <p className="mt-4">
                                    <span className="text-3xl font-bold tabular-nums">{plan.amount_minor === 0 ? 'Free' : plan.amount_formatted}</span>
                                    {plan.amount_minor > 0 && <span className="text-sm text-muted-foreground"> / {plan.interval}</span>}
                                </p>
                                {plan.features && (
                                    <ul className="mt-5 flex-1 space-y-2 text-sm">
                                        {planRows(plan.features, catalogCount).map((row, i) => (
                                            <li key={i} className={`flex items-start gap-2 ${row.ok ? '' : 'text-muted-foreground'}`}>
                                                {row.ok ? (
                                                    <Check className="mt-0.5 h-4 w-4 shrink-0 text-success" aria-hidden="true" />
                                                ) : (
                                                    <Minus className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                                                )}
                                                <span>
                                                    <span className="sr-only">{row.ok ? 'Included: ' : 'Not included: '}</span>
                                                    {row.text}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Button asChild className="mt-6 w-full" variant={plan.popular ? 'primary' : 'secondary'}>
                                    <Link href={plan.amount_minor === 0 ? (signedIn ? '/submit' : '/register') : planHref}>
                                        {plan.amount_minor === 0 ? 'List your product' : monetization_enabled ? `Choose ${plan.name}` : 'Get started free'}
                                    </Link>
                                </Button>
                            </Card>
                        ))}
                    </div>
                    <p className="mt-4 text-center text-sm text-muted-foreground">
                        See exactly what social proof looks like in{' '}
                        <Link href={signedIn ? '/owner/social-proof' : '/register'} className="text-primary hover:underline">
                            Owner → Social proof
                        </Link>
                        . Cancel any time.
                    </p>
                </section>

                {sponsored.length > 0 && (
                    <section id="sponsored" aria-labelledby="sponsored-heading" className="mt-16 scroll-mt-24">
                        <div className="flex items-center gap-2">
                            <Megaphone className="h-5 w-5 text-primary" aria-hidden="true" />
                            <h2 id="sponsored-heading" className="text-2xl font-semibold tracking-tight">
                                Sponsored placements
                            </h2>
                        </div>
                        <p className="mt-2 max-w-2xl text-muted-foreground">
                            Feature your product in a clearly labelled Sponsored row. One-off payment, no subscription, and it never changes
                            organic rankings or reviews.
                        </p>
                        <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            {sponsored.map((s) => (
                                <Card key={s.key} className="flex flex-col p-6">
                                    <h3 className="font-semibold">{s.name}</h3>
                                    <p className="mt-1 text-sm text-muted-foreground">{s.slot ? SLOT_LABELS[s.slot] ?? s.slot : ''}</p>
                                    {s.tagline && <p className="mt-2 text-sm">{s.tagline}</p>}
                                    <p className="mt-4 flex-1">
                                        <span className="text-2xl font-bold tabular-nums">{s.amount_formatted}</span>
                                        <span className="text-sm text-muted-foreground"> for {s.duration_days} days</span>
                                    </p>
                                    <Button asChild variant="secondary" className="mt-5 w-full">
                                        <Link href={sponsorHref}>{monetization_enabled ? 'Sponsor your product' : 'Coming soon'}</Link>
                                    </Button>
                                </Card>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
