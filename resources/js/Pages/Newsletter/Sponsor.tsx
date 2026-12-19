import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, Textarea } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, useForm } from '@inertiajs/react';
import { ClipboardCheck, Megaphone, Users } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Props {
    siteName: string;
    honeypot: string;
    seo: { title: string; description: string; canonical: string };
}

const MESSAGE_MIN = 20;

const steps = [
    {
        icon: Users,
        title: 'An audience of builders',
        body: 'Subscribers follow new micro-SaaS and AI launches, tools and community discussions from the directory.',
    },
    {
        icon: Megaphone,
        title: 'Clearly labelled placements',
        body: 'Sponsored mentions are always marked as sponsored and kept separate from organic rankings and reviews.',
    },
    {
        icon: ClipboardCheck,
        title: 'Reviewed by a person',
        body: 'Each inquiry is reviewed by the team for fit. Formats, timing and pricing are discussed directly with you.',
    },
];

export default function Sponsor({ siteName, honeypot, seo }: Props) {
    const form = useForm<Record<string, string>>({
        name: '',
        email: '',
        company: '',
        website: '',
        message: '',
        timing: '',
        [honeypot]: '',
    });
    const [sent, setSent] = useState(false);
    const messageLength = form.data.message.trim().length;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/newsletter/sponsor', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setSent(true);
            },
        });
    };

    const field = (key: string) => ({
        id: `sponsor-${key}`,
        value: form.data[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
        'aria-invalid': Boolean(form.errors[key]),
        'aria-describedby': form.errors[key] ? `sponsor-${key}-error` : undefined,
    });

    return (
        <PublicLayout>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
                <link head-key="canonical" rel="canonical" href={seo.canonical} />
            </Head>
            <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8">
                <AdminFlash />
                <div className="grid gap-10 lg:grid-cols-[1fr_1.1fr]">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wider text-primary">Newsletter sponsorship</p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight">Sponsor the {siteName} newsletter</h1>
                        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                            Put your product in front of founders and makers who follow new software launches. Tell us what you
                            would like to promote, and we will get in touch if there is a good fit.
                        </p>

                        <ul className="mt-8 space-y-5">
                            {steps.map(({ icon: Icon, title, body }) => (
                                <li key={title} className="flex gap-3">
                                    <span className="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary">
                                        <Icon className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-foreground">{title}</h2>
                                        <p className="mt-0.5 text-sm text-muted-foreground">{body}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <p className="mt-8 rounded-lg border border-border bg-muted/40 p-4 text-xs leading-relaxed text-muted-foreground">
                            Sending an inquiry does not reserve a slot or commit you to anything. Availability and pricing are not
                            guaranteed and are only confirmed in a direct reply from the team.
                        </p>
                    </div>

                    <Card className="p-6">
                        {sent ? (
                            <div role="status" className="py-8 text-center">
                                <ClipboardCheck className="mx-auto h-8 w-8 text-success" aria-hidden="true" />
                                <h2 className="mt-3 text-lg font-semibold">Inquiry received</h2>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Thanks for your interest. The team reviews every request and will reply if there is a fit.
                                </p>
                                <Button type="button" variant="secondary" className="mt-5" onClick={() => setSent(false)}>
                                    Send another inquiry
                                </Button>
                            </div>
                        ) : (
                            <form onSubmit={submit} className="space-y-4" noValidate>
                                <h2 className="text-lg font-semibold">Tell us about your sponsorship</h2>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="sponsor-name">Your name</Label>
                                        <Input {...field('name')} autoComplete="name" required maxLength={120} />
                                        <FieldError id="sponsor-name-error" message={form.errors.name} />
                                    </div>
                                    <div>
                                        <Label htmlFor="sponsor-email">Work email</Label>
                                        <Input {...field('email')} type="email" autoComplete="email" required maxLength={255} />
                                        <FieldError id="sponsor-email-error" message={form.errors.email} />
                                    </div>
                                    <div>
                                        <Label htmlFor="sponsor-company">Company or product</Label>
                                        <Input {...field('company')} autoComplete="organization" required maxLength={160} />
                                        <FieldError id="sponsor-company-error" message={form.errors.company} />
                                    </div>
                                    <div>
                                        <Label htmlFor="sponsor-website">Website (optional)</Label>
                                        <Input {...field('website')} type="url" placeholder="https://" inputMode="url" maxLength={500} />
                                        <FieldError id="sponsor-website-error" message={form.errors.website} />
                                    </div>
                                </div>
                                <div>
                                    <Label htmlFor="sponsor-message">What would you like to promote?</Label>
                                    <Textarea
                                        {...field('message')}
                                        rows={5}
                                        required
                                        maxLength={3000}
                                        placeholder="Your product, who it is for, and what you hope the sponsorship achieves."
                                    />
                                    <div className="mt-1 flex justify-between gap-3">
                                        <FieldError id="sponsor-message-error" message={form.errors.message} />
                                        <span
                                            className={`ml-auto text-[11px] tabular-nums ${
                                                messageLength > 0 && messageLength < MESSAGE_MIN ? 'text-destructive' : 'text-muted-foreground'
                                            }`}
                                        >
                                            {messageLength < MESSAGE_MIN ? `At least ${MESSAGE_MIN} characters` : `${messageLength}/3000`}
                                        </span>
                                    </div>
                                </div>
                                <div>
                                    <Label htmlFor="sponsor-timing">Preferred timing (optional)</Label>
                                    <Input {...field('timing')} placeholder="e.g. a launch in March, or flexible" maxLength={160} />
                                    <FieldError id="sponsor-timing-error" message={form.errors.timing} />
                                </div>

                                {/* Honeypot: hidden from people and assistive tech; bots that fill it are dropped. */}
                                <div aria-hidden="true" className="absolute -left-[10000px] h-px w-px overflow-hidden">
                                    <label htmlFor={`sponsor-${honeypot}`}>Leave this field empty</label>
                                    <input
                                        id={`sponsor-${honeypot}`}
                                        name={honeypot}
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={form.data[honeypot]}
                                        onChange={(e) => form.setData(honeypot, e.target.value)}
                                    />
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    We only use these details to reply to your inquiry. Nothing is booked or charged.
                                </p>
                                <Button type="submit" disabled={form.processing}>
                                    {form.processing ? 'Sending…' : 'Send inquiry'}
                                </Button>
                            </form>
                        )}
                    </Card>
                </div>
            </div>
        </PublicLayout>
    );
}
