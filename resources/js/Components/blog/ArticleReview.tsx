import { useLiveReload } from '@/Components/blog/BlogAdmin';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect } from '@/Components/ui/Input';
import { formatDateTime } from '@/lib/format';
import { router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Loader2, XCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export interface ReviewPost {
    id: number;
    slug: string;
    status: string;
    planned_at: string | null;
    validation: { passed: boolean; checks: { key: string; label: string; status: 'pass' | 'warn' | 'fail'; message: string }[]; remarks?: string[] } | null;
    sections: string[];
    section_run: { id: number; status: string; error: string | null } | null;
}

const icons = {
    pass: <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-success" aria-label="Passed" />,
    warn: <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-warning" aria-label="Warning" />,
    fail: <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-destructive" aria-label="Failed" />,
};

/** Quality checks and approval of an article, and rewriting one of its sections. `dirty`: the form has unsaved changes. */
export function ArticleReview({ post, dirty, onRewritten }: { post: ReviewPost; dirty: boolean; onRewritten: () => void }) {
    const [at, setAt] = useState('');
    const [section, setSection] = useState(0);
    const [instructions, setInstructions] = useState('');
    const [error, setError] = useState<string>();
    const running = !!post.section_run && ['queued', 'running'].includes(post.section_run.status);
    const wasRunning = useRef(running);
    useLiveReload(running, ['post'], 4000);
    useEffect(() => {
        if (wasRunning.current && !running) onRewritten();
        wasRunning.current = running;
    }, [running, onRewritten]);

    const send = (action: string, data: Record<string, string | number>) =>
        router.post(`/admin/blog/${post.id}/${action}`, data, { preserveScroll: true, onStart: () => setError(undefined), onError: (e) => setError(Object.values(e)[0]) });
    const planned = post.planned_at && new Date(post.planned_at) > new Date() ? post.planned_at : null;
    const failed = post.validation?.checks.filter((c) => c.status === 'fail').length ?? 0;

    return (
        <>
            {['review', 'draft'].includes(post.status) && (
                <Card className="space-y-3 p-6">
                    <h2 className="font-semibold">{post.status === 'review' ? 'Waiting for your approval' : 'Publish this draft'}</h2>
                    {failed > 0 && (
                        <p className="text-sm text-destructive">
                            {failed} quality {failed === 1 ? 'check' : 'checks'} failed. See below.
                        </p>
                    )}
                    {dirty && <p className="text-sm text-warning">Save your changes first.</p>}
                    {planned && (
                        <Button className="w-full" disabled={dirty} onClick={() => send('approve', { publish: 'planned' })}>
                            Approve for {formatDateTime(planned)}
                        </Button>
                    )}
                    <Button className="w-full" variant={planned ? 'secondary' : 'primary'} disabled={dirty} onClick={() => send('approve', { publish: 'now' })}>
                        Approve and publish now
                    </Button>
                    <div>
                        <Label htmlFor="approve-at">Or publish at (your local time)</Label>
                        <div className="space-y-2">
                            <Input id="approve-at" type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} />
                            <Button className="w-full" variant="secondary" disabled={dirty || !at} onClick={() => send('approve', { publish: 'at', at: new Date(at).toISOString() })}>
                                Schedule
                            </Button>
                        </div>
                    </div>
                    <FieldError message={error} />
                </Card>
            )}

            {post.validation && (
                <Card className="p-6">
                    <h2 className="font-semibold">Quality checks</h2>
                    <ul className="mt-3 space-y-2 text-sm">
                        {post.validation.checks.map((c) => (
                            <li key={c.key} className="flex gap-2">
                                {icons[c.status]}
                                <span className="min-w-0 break-words">
                                    {c.label}
                                    {c.message && <span className="block text-xs text-muted-foreground">{c.message}</span>}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {post.validation.remarks && post.validation.remarks.length > 0 && (
                        <div className="mt-4 border-t border-border pt-3 text-sm">
                            <p className="font-medium">Remarks of the reviewer</p>
                            <ul className="mt-1 list-disc space-y-1 pl-4 text-muted-foreground">
                                {post.validation.remarks.map((r) => (
                                    <li key={r}>{r}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                    <p className="mt-3 text-xs text-muted-foreground">Checked when the article was written, not after later edits.</p>
                </Card>
            )}

            {post.sections.length > 0 && (
                <Card className="space-y-3 p-6">
                    <h2 className="font-semibold">Rewrite a section with AI</h2>
                    <div>
                        <Label htmlFor="section">Section</Label>
                        <NativeSelect id="section" value={section} onChange={(e) => setSection(Number(e.target.value))}>
                            {post.sections.map((s, i) => (
                                <option key={i} value={i}>
                                    {s}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div>
                        <Label htmlFor="instructions">What should change (optional)</Label>
                        <Input id="instructions" value={instructions} onChange={(e) => setInstructions(e.target.value)} placeholder="Shorter, with an example" />
                    </div>
                    <Button variant="secondary" className="w-full" disabled={running || dirty} onClick={() => send('sections', { section, instructions })}>
                        {running && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />}
                        {running ? 'Rewriting…' : 'Rewrite section'}
                    </Button>
                    {dirty && <p className="text-xs text-warning">Save your changes first, or the rewrite would replace them.</p>}
                    {!['review', 'draft'].includes(post.status) && <FieldError message={error} />}
                    {post.section_run?.status === 'failed' && <p className="text-xs text-destructive">{post.section_run.error}</p>}
                </Card>
            )}
        </>
    );
}
