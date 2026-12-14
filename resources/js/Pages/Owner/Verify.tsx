import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Globe, Mail, ShieldCheck } from 'lucide-react';
import { FormEvent } from 'react';

interface Props {
    product: {
        id: number;
        name: string;
        slug: string;
        website_url: string | null;
        domain: string | null;
        is_owned: boolean;
        is_owned_by_me: boolean;
    };
    claim: {
        id: number;
        method: 'dns_txt' | 'file' | 'domain_email';
        status: 'pending' | 'verified' | 'rejected' | 'expired';
        token: string;
        domain: string;
        expected_dns_value: string;
        verification_file_path: string;
        verification_email: string | null;
        failure_reason: string | null;
        last_checked_at: string | null;
        verified_at: string | null;
    } | null;
    user_email: string;
}

export default function Verify({ product, claim, user_email }: Props) {
    const form = useForm({
        method: (claim?.method ?? 'dns_txt') as 'dns_txt' | 'file' | 'domain_email',
        verification_email: claim?.verification_email ?? user_email,
    });

    const start = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/products/${encodeURIComponent(product.slug)}/claim`, { preserveScroll: true });
    };

    const verifyNow = () => {
        if (!claim) return;
        router.post(`/owner/claims/${claim.id}/verify`, {}, { preserveScroll: true });
    };

    return (
        <DashboardLayout>
            <Head title={`Claim ${product.name}`} />
            <AdminFlash />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Claim {product.name}</h1>
                    {product.domain && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Verify ownership of <strong>{product.domain}</strong> to manage this listing and respond to reviews.
                        </p>
                    )}
                </div>
                <Button asChild variant="secondary">
                    <Link href={`/products/${product.slug}`}>Back to product</Link>
                </Button>
            </div>

            {product.is_owned_by_me ? (
                <Card className="p-6">
                    <div className="flex items-start gap-3">
                        <CheckCircle2 className="mt-0.5 h-6 w-6 shrink-0 text-success" aria-hidden="true" />
                        <div>
                            <h2 className="text-lg font-semibold">You are the verified owner of {product.name}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                You can respond to reviews and schedule product launches.
                            </p>
                            <div className="mt-4 flex gap-2">
                                <Button asChild>
                                    <Link href="/owner/launches/create">Schedule a launch</Link>
                                </Button>
                                <Button asChild variant="secondary">
                                    <Link href={`/products/${product.slug}`}>View product</Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                </Card>
            ) : product.is_owned ? (
                <Card className="p-6">
                    <p className="text-sm text-muted-foreground">
                        This product already has a verified owner. Contact support if you believe this is an error.
                    </p>
                </Card>
            ) : (
                <div className="space-y-6">
                    <Card className="p-6">
                        <h2 className="mb-4 text-lg font-semibold">1. Choose a verification method</h2>
                        <form onSubmit={start} className="space-y-4">
                            <fieldset className="space-y-3">
                                <legend className="sr-only">Verification method</legend>
                                <label className="flex cursor-pointer items-start gap-3 rounded-md border border-border p-3">
                                    <input
                                        type="radio"
                                        name="method"
                                        value="dns_txt"
                                        checked={form.data.method === 'dns_txt'}
                                        onChange={() => form.setData('method', 'dns_txt')}
                                        className="mt-1"
                                    />
                                    <div>
                                        <span className="inline-flex items-center gap-1.5 font-medium">
                                            <Globe className="h-4 w-4 text-primary" aria-hidden="true" />
                                            DNS TXT record (recommended)
                                        </span>
                                        <p className="text-xs text-muted-foreground">
                                            Add a TXT record to {product.domain ?? 'your domain'} or _aidirectory.{product.domain ?? 'your domain'}.
                                        </p>
                                    </div>
                                </label>

                                <label className="flex cursor-pointer items-start gap-3 rounded-md border border-border p-3">
                                    <input
                                        type="radio"
                                        name="method"
                                        value="file"
                                        checked={form.data.method === 'file'}
                                        onChange={() => form.setData('method', 'file')}
                                        className="mt-1"
                                    />
                                    <div>
                                        <span className="inline-flex items-center gap-1.5 font-medium">
                                            <ShieldCheck className="h-4 w-4 text-primary" aria-hidden="true" />
                                            Well-known verification file
                                        </span>
                                        <p className="text-xs text-muted-foreground">
                                            Host a plain-text file under /.well-known/aidirectory-&lt;token&gt;.txt on {product.domain ?? 'your domain'}.
                                        </p>
                                    </div>
                                </label>

                                <label className="flex cursor-pointer items-start gap-3 rounded-md border border-border p-3">
                                    <input
                                        type="radio"
                                        name="method"
                                        value="domain_email"
                                        checked={form.data.method === 'domain_email'}
                                        onChange={() => form.setData('method', 'domain_email')}
                                        className="mt-1"
                                    />
                                    <div className="flex-1">
                                        <span className="inline-flex items-center gap-1.5 font-medium">
                                            <Mail className="h-4 w-4 text-primary" aria-hidden="true" />
                                            Domain email address
                                        </span>
                                        <p className="text-xs text-muted-foreground">
                                            Verify using your verified account email on @{product.domain ?? 'your-domain'} (free email providers are not accepted).
                                        </p>
                                    </div>
                                </label>
                            </fieldset>

                            {form.data.method === 'domain_email' && (
                                <div>
                                    <Label htmlFor="verification_email">Domain email</Label>
                                    <Input
                                        id="verification_email"
                                        type="email"
                                        value={form.data.verification_email}
                                        onChange={(e) => form.setData('verification_email', e.target.value)}
                                        placeholder={`you@${product.domain ?? 'example.com'}`}
                                        aria-invalid={!!form.errors.verification_email}
                                    />
                                    <FieldError message={form.errors.verification_email} />
                                </div>
                            )}

                            <FieldError message={form.errors.method} />
                            <Button type="submit" disabled={form.processing}>
                                {claim && claim.status === 'pending' ? 'Regenerate token' : 'Generate verification token'}
                            </Button>
                        </form>
                    </Card>

                    {claim && claim.status === 'pending' && (
                        <Card className="p-6">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h2 className="text-lg font-semibold">2. Complete verification</h2>
                                <Badge variant="default">Pending</Badge>
                            </div>

                            {claim.method === 'dns_txt' && (
                                <div className="space-y-2 text-sm">
                                    <p>Add a DNS TXT record to <code>{claim.domain}</code> (or <code>_aidirectory.{claim.domain}</code>) with value:</p>
                                    <pre className="overflow-x-auto rounded-md bg-muted p-3 text-xs">{claim.expected_dns_value}</pre>
                                </div>
                            )}

                            {claim.method === 'file' && (
                                <div className="space-y-2 text-sm">
                                    <p>Publish a <code>text/plain</code> file at:</p>
                                    <pre className="overflow-x-auto rounded-md bg-muted p-3 text-xs">
                                        https://{claim.domain}
                                        {claim.verification_file_path}
                                    </pre>
                                    <p>Containing the token:</p>
                                    <pre className="overflow-x-auto rounded-md bg-muted p-3 text-xs">{claim.token}</pre>
                                </div>
                            )}

                            {claim.method === 'domain_email' && (
                                <p className="text-sm">
                                    We will confirm that your verified account email matches <strong>{claim.verification_email}</strong> on{' '}
                                    <strong>{claim.domain}</strong>.
                                </p>
                            )}

                            {claim.failure_reason && (
                                <p role="alert" className="mt-4 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                                    Last check failed: {claim.failure_reason}
                                </p>
                            )}

                            <div className="mt-5">
                                <Button onClick={verifyNow}>Verify ownership now</Button>
                            </div>
                        </Card>
                    )}
                </div>
            )}
        </DashboardLayout>
    );
}
