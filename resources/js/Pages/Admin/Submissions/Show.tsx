import { AdminFlash } from '@/Components/admin/AdminFlash';
import { ConfirmDialog } from '@/Components/admin/ConfirmDialog';
import { Provenance, SourceBadge } from '@/Components/domain/SourceBadge';
import { SubmissionStatusBadge } from '@/Components/domain/SubmissionStatusBadge';
import { Button } from '@/Components/ui/Button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { FormEvent, useId, useState } from 'react';
import { FlagBadges } from './Index';

interface Props {
    submission: {
        id: number; status: string; domain: string; submitted_url: string; submitter: string | null; submitter_since: string | null;
        submitted_at: string | null; reviewed_at: string | null; reviewed_by: string | null; rejection_reason: string | null; is_own: boolean;
    };
    product: {
        id: number; name: string; slug: string; status: string; tagline: string | null; description: string | null; website_url: string | null;
        pricing_model: string | null; product_type: string | null; categories: { id: number; name: string }[]; tags: string[]; features: string[];
        links: { label: string; url: string }[];
    };
    suggested: { name: string; tagline: string; description: string };
    provenance: Record<string, Provenance>;
    sources: { field: string; source: string; confidence: number; excerpt: string | null }[];
    flags: { low_confidence: string[]; unmapped_category: boolean; duplicate_suspicion: boolean };
    assets: { logo_url: string | null; screenshot_url: string | null };
    history: { at: string; action: string; actor: string | null; detail: string | null }[];
    presets: Record<string, string>;
    can: { moderate: boolean };
}

function Field({ label, children, badge }: { label: string; children: React.ReactNode; badge?: React.ReactNode }) {
    return (
        <div>
            <div className="mb-1 flex flex-wrap items-center gap-2">
                <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{label}</h3>
                {badge}
            </div>
            <div className="text-sm">{children}</div>
        </div>
    );
}

export default function SubmissionShow({ submission, product, suggested, provenance, sources, flags, assets, history, presets, can }: Props) {
    const [approving, setApproving] = useState(false);
    const [rejecting, setRejecting] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [preset, setPreset] = useState(Object.keys(presets)[0] ?? 'other');
    const [note, setNote] = useState('');
    const id = useId();

    const approve = () =>
        router.post(`/admin/submissions/${submission.id}/approve`, {}, {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (e) => setErrors(e),
        });
    const reject = (e: FormEvent) => {
        e.preventDefault();
        router.post(`/admin/submissions/${submission.id}/reject`, { preset, note }, {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (errs) => setErrors(errs),
        });
    };

    return (
        <AdminLayout>
            <Head title={`Review ${product.name}`} />
            <AdminFlash />
            <div className="mb-2"><Link href="/admin/submissions" className="text-sm text-primary underline">Back to submissions</Link></div>
            <div className="mb-6 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{product.name}</h1>
                <SubmissionStatusBadge status={submission.status} />
            </div>

            {submission.is_own && submission.status === 'submitted' && (
                <p role="status" className="mb-4 rounded-md border border-border bg-muted p-3 text-sm">You submitted this listing, so another moderator has to decide on it.</p>
            )}
            {errors.status && <p role="alert" className="mb-4 text-sm text-destructive">{errors.status}</p>}

            <div className="mb-4 flex flex-wrap items-center gap-2"><span className="text-sm text-muted-foreground">Flags:</span><FlagBadges flags={flags} /></div>

            <div className="grid gap-6 lg:grid-cols-[1fr_18rem]">
                <div className="space-y-6">
                    <Card>
                        <CardHeader><CardTitle>Submitted listing</CardTitle></CardHeader>
                        <CardContent className="space-y-4">
                            <Field label="Name" badge={<SourceBadge info={provenance.name} />}>{product.name}</Field>
                            <Field label="Website">
                                {/* Shown as text: a moderator should read the address before deciding to open it. */}
                                <span className="break-all">{product.website_url}</span>
                            </Field>
                            <Field label="Tagline" badge={<SourceBadge info={provenance.tagline} />}>{product.tagline ?? <span className="text-muted-foreground">None</span>}</Field>
                            <Field label="Description" badge={<SourceBadge info={provenance.description} />}>
                                {/* Plain text with line breaks. Never HTML. */}
                                <p className="whitespace-pre-line">{product.description ?? 'None'}</p>
                            </Field>
                            <Field label="Categories" badge={<SourceBadge info={provenance.categories} />}>
                                {product.categories.length ? product.categories.map((c) => c.name).join(', ') : <span className="text-muted-foreground">None chosen</span>}
                            </Field>
                            <Field label="Tags">{product.tags.length ? product.tags.join(', ') : <span className="text-muted-foreground">None</span>}</Field>
                            <Field label="Pricing" badge={<SourceBadge info={provenance.pricing_model} />}>{product.pricing_model ?? 'unknown'}</Field>
                            <Field label="Features">
                                {product.features.length ? <ul className="list-disc pl-5">{product.features.map((f, i) => <li key={i}>{f}</li>)}</ul> : <span className="text-muted-foreground">None</span>}
                            </Field>
                            <Field label="Links">
                                {product.links.length ? <ul className="space-y-1">{product.links.map((l, i) => <li key={i}>{l.label}: <span className="break-all text-muted-foreground">{l.url}</span></li>)}</ul> : <span className="text-muted-foreground">None</span>}
                            </Field>
                        </CardContent>
                    </Card>

                    {(suggested.name !== product.name || suggested.tagline !== (product.tagline ?? '') || suggested.description !== (product.description ?? '')) && (
                        <Card>
                            <CardHeader><CardTitle>What the analysis suggested</CardTitle></CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <p className="text-muted-foreground">The submitter changed some of these fields.</p>
                                <Field label="Name">{suggested.name || 'None'}</Field>
                                <Field label="Tagline">{suggested.tagline || 'None'}</Field>
                                <Field label="Description"><p className="whitespace-pre-line">{suggested.description || 'None'}</p></Field>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader><CardTitle>Sources</CardTitle></CardHeader>
                        <CardContent>
                            {sources.length === 0 ? <p className="text-sm text-muted-foreground">No source records.</p> : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <caption className="sr-only">Where each value came from</caption>
                                        <thead className="text-xs uppercase text-muted-foreground"><tr><th scope="col" className="py-1 pr-3">Field</th><th scope="col" className="py-1 pr-3">Source</th><th scope="col" className="py-1 pr-3">Confidence</th><th scope="col" className="py-1">Value</th></tr></thead>
                                        <tbody className="divide-y divide-border">
                                            {sources.map((s, i) => (
                                                <tr key={i}><td className="py-1 pr-3">{s.field}</td><td className="py-1 pr-3">{s.source}</td><td className="py-1 pr-3">{Math.round(s.confidence * 100)}%</td><td className="py-1 break-all text-muted-foreground">{s.excerpt}</td></tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle>History</CardTitle></CardHeader>
                        <CardContent>
                            {history.length === 0 ? <p className="text-sm text-muted-foreground">Nothing recorded yet.</p> : (
                                <ol className="space-y-2 text-sm">
                                    {history.map((h, i) => (
                                        <li key={i}>
                                            <span className="font-medium">{h.action}</span> <span className="text-muted-foreground">by {h.actor ?? 'system'} · {h.at ? new Date(h.at).toLocaleString() : ''}</span>
                                            {h.detail && <p className="whitespace-pre-line text-muted-foreground">{h.detail}</p>}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <aside className="space-y-6" aria-label="Images and decision">
                    <Card>
                        <CardHeader><CardTitle>Decision</CardTitle></CardHeader>
                        <CardContent className="space-y-3">
                            <dl className="space-y-1 text-sm">
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">Submitted by</dt><dd>{submission.submitter ?? 'unknown'}</dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">Member since</dt><dd>{submission.submitter_since ?? ''}</dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">Submitted</dt><dd>{submission.submitted_at ? new Date(submission.submitted_at).toLocaleString() : ''}</dd></div>
                                {submission.reviewed_at && <div className="flex justify-between gap-2"><dt className="text-muted-foreground">Decided by</dt><dd>{submission.reviewed_by ?? 'unknown'}</dd></div>}
                            </dl>
                            {submission.rejection_reason && <p className="whitespace-pre-line rounded-md bg-muted p-2 text-sm">Reason: {submission.rejection_reason}</p>}
                            {can.moderate && (
                                <div className="flex gap-2">
                                    <Button onClick={() => setApproving(true)} disabled={busy}>Approve</Button>
                                    <Button variant="destructive" onClick={() => { setErrors({}); setRejecting(true); }} disabled={busy}>Reject...</Button>
                                </div>
                            )}
                            {submission.status === 'approved' && product.status === 'published' && <Button asChild variant="secondary"><Link href={`/products/${product.slug}`}>View live listing</Link></Button>}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle>Images</CardTitle></CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <div className="mb-1 flex flex-wrap items-center gap-2"><span className="text-sm font-medium">Logo</span><SourceBadge info={provenance.logo} /></div>
                                {assets.logo_url ? <img src={assets.logo_url} alt={`Logo for ${product.name}`} className="h-20 w-20 rounded-md border border-border object-contain" /> : <p className="text-sm text-muted-foreground">No logo.</p>}
                            </div>
                            <div>
                                <div className="mb-1 flex flex-wrap items-center gap-2"><span className="text-sm font-medium">Screenshot</span><SourceBadge info={provenance.screenshot} /></div>
                                {assets.screenshot_url ? <img src={assets.screenshot_url} alt={`Screenshot of ${submission.domain}`} className="w-full rounded-md border border-border" /> : <p className="text-sm text-muted-foreground">No screenshot.</p>}
                            </div>
                        </CardContent>
                    </Card>
                </aside>
            </div>

            <ConfirmDialog
                open={approving}
                onOpenChange={setApproving}
                title={`Approve ${product.name}?`}
                description="The listing goes live on the homepage and in the directory, and the submitter is notified."
                confirmLabel="Approve"
                processing={busy}
                onConfirm={approve}
            />

            <Dialog open={rejecting} onOpenChange={setRejecting}>
                <DialogContent>
                    <form onSubmit={reject}>
                        <DialogHeader>
                            <DialogTitle>Reject {product.name}?</DialogTitle>
                            <DialogDescription>The submitter is emailed the reason.</DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3">
                            <div>
                                <Label htmlFor={`${id}-preset`}>Reason</Label>
                                <NativeSelect id={`${id}-preset`} value={preset} onChange={(e) => setPreset(e.target.value)}>
                                    {Object.entries(presets).map(([k, label]) => <option key={k} value={k}>{label}</option>)}
                                </NativeSelect>
                                <FieldError message={errors.preset} />
                            </div>
                            <div>
                                <Label htmlFor={`${id}-note`}>Note to the submitter{preset === 'other' ? '' : ' (optional)'}</Label>
                                <Textarea id={`${id}-note`} value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} aria-invalid={!!errors.note} aria-describedby={`${id}-note-error`} />
                                <p className="mt-1 text-xs text-muted-foreground">{note.length}/500</p>
                                <FieldError id={`${id}-note-error`} message={errors.note} />
                            </div>
                            <FieldError message={errors.status} />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="secondary" onClick={() => setRejecting(false)}>Cancel</Button>
                            <Button type="submit" variant="destructive" disabled={busy}>{busy ? 'Working...' : 'Reject'}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
