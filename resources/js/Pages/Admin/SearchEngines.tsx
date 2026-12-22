import { useLiveReload } from '@/Components/blog/BlogAdmin';
import { Badge, BadgeVariant } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { FormEvent, ReactNode } from 'react';

type Switch = 'enabled' | 'indexnow_enabled' | 'google_enabled' | 'blog' | 'products' | 'forum';
type Status = 'pending' | 'submitted' | 'failed' | 'skipped';

interface Submission {
    id: number;
    engine: 'indexnow' | 'google';
    url: string;
    event: 'published' | 'updated' | 'removed' | 'manual';
    status: Status;
    attempts: number;
    http_status: number | null;
    message: string | null;
    next_attempt_at: string | null;
    updated_at: string | null;
}

interface Props {
    settings: Record<Switch, boolean> & { google_property: string };
    setup: {
        external_allowed: boolean;
        host: string;
        sitemap_url: string;
        indexnow_key_set: boolean;
        google_key_set: boolean;
        google_account: string | null;
        stalled: boolean;
    };
    submissions: { data: Submission[]; links: PaginationLink[] };
    filter: Status | null;
}

const statuses: Record<Status, { label: string; variant: BadgeVariant }> = {
    pending: { label: 'Waiting', variant: 'primary' },
    submitted: { label: 'Submitted', variant: 'success' },
    failed: { label: 'Failed', variant: 'destructive' },
    skipped: { label: 'Not sent', variant: 'default' },
};
const events = { published: 'New', updated: 'Changed', removed: 'Removed', manual: 'Submitted by hand' };
const time = (iso: string | null) => (iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '');

function Check({ checked, onChange, title, children }: { checked: boolean; onChange: (on: boolean) => void; title: string; children?: ReactNode }) {
    return (
        <label className="flex items-start gap-3 text-sm">
            <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-border" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span>
                <span className="font-medium">{title}</span>
                {children && <span className="block text-muted-foreground">{children}</span>}
            </span>
        </label>
    );
}

export default function SearchEngines({ settings, setup, submissions, filter }: Props) {
    const form = useForm({ ...settings, google_credentials: '' });
    const manual = useForm({ scope: 'recent', url: '' });
    const d = form.data;
    useLiveReload(true, ['submissions', 'setup'], submissions.data.some((s) => s.status === 'pending') ? 10000 : 30000);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/search-engines', { preserveScroll: true, onSuccess: () => form.setData('google_credentials', '') });
    };
    const submitNow = (e: FormEvent) => {
        e.preventDefault();
        manual.post('/admin/search-engines/submit', { preserveScroll: true });
    };
    const newKey = () => {
        if (window.confirm('Create a new key? The current key stops working at once.')) router.post('/admin/search-engines/key', {}, { preserveScroll: true });
    };
    const forgetGoogle = () => {
        if (window.confirm('Remove the Google key? Google is switched off until you add another one.')) {
            router.delete('/admin/search-engines/google', { preserveScroll: true, onSuccess: () => form.setData('google_enabled', false) });
        }
    };
    const ready = (settings.indexnow_enabled && setup.indexnow_key_set) || (settings.google_enabled && setup.google_key_set);

    return (
        <AdminLayout>
            <Head title="Search engines" />
            <h1 className="text-2xl font-semibold tracking-tight">Search engines</h1>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                Tells Bing and Google when a blog post, product or forum thread is published, changed or removed. This helps them find it sooner. Neither of them promises to
                visit or list a page.
            </p>

            {!setup.external_allowed && (
                <Card className="mt-6 max-w-4xl p-4 text-sm text-warning">
                    This copy of the site does not contact search engines, because it is not the live site. You can change the settings, but nothing is sent.
                </Card>
            )}
            {setup.stalled && (
                <Card className="mt-6 max-w-4xl p-4 text-sm text-destructive">
                    Submissions have been waiting for more than ten minutes. Check that the scheduler and the queue worker (Horizon) are running on the server.
                </Card>
            )}

            <form onSubmit={save} className="my-6 max-w-4xl space-y-6">
                <Card className="space-y-4 p-6">
                    <h2 className="font-semibold">Automatic submission</h2>
                    <Check checked={d.enabled} onChange={(on) => form.setData('enabled', on)} title="Submit new pages automatically">
                        Covers everything that goes public: your own posts, approved products, scheduled posts and AI-written articles and threads. Drafts, hidden pages and pages marked
                        “noindex” are never sent.
                    </Check>
                    <fieldset className="flex flex-wrap gap-x-6 gap-y-3 border-t border-border pt-4">
                        <legend className="sr-only">Content types</legend>
                        <Check checked={d.blog} onChange={(on) => form.setData('blog', on)} title="Blog posts" />
                        <Check checked={d.products} onChange={(on) => form.setData('products', on)} title="Products" />
                        <Check checked={d.forum} onChange={(on) => form.setData('forum', on)} title="Forum threads" />
                    </fieldset>
                </Card>

                <Card className="space-y-4 p-6">
                    <h2 className="font-semibold">Bing (IndexNow)</h2>
                    <Check checked={d.indexnow_enabled} onChange={(on) => form.setData('indexnow_enabled', on)} title="Send page addresses to Bing">
                        Uses IndexNow, which also passes them on to other search engines that take part, such as Yandex. No Bing account is needed: a key is created when you save.
                    </Check>
                    {setup.indexnow_key_set && (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <Badge variant="success">Key is set</Badge>
                            <a href="/admin/search-engines/key-file" target="_blank" rel="noreferrer" className="font-medium text-primary hover:underline">
                                Open the key file
                            </a>
                            <Button type="button" variant="secondary" onClick={newKey}>
                                Create a new key
                            </Button>
                            <p className="w-full text-muted-foreground">The key file must open for everyone and show one line of letters and numbers. That is how Bing knows the site is yours.</p>
                        </div>
                    )}
                </Card>

                <Card className="space-y-4 p-6">
                    <h2 className="font-semibold">Google (Search Console)</h2>
                    <Check checked={d.google_enabled} onChange={(on) => form.setData('google_enabled', on)} title="Submit the sitemap to Google">
                        Google does not accept single pages from blogs, directories or forums. What it supports is the sitemap, a list of all your pages with the date each one last changed.
                        It is submitted again after new content, at most once an hour.
                    </Check>
                    <details className="text-sm text-muted-foreground" open={!setup.google_key_set}>
                        <summary className="cursor-pointer font-medium text-foreground">How to connect Google</summary>
                        <ol className="mt-2 list-decimal space-y-1 pl-5">
                            <li>Add and verify {setup.host} in Google Search Console, if you have not done so yet.</li>
                            <li>In Google Cloud, create a project and switch on the “Google Search Console API”.</li>
                            <li>Under IAM &amp; Admin → Service Accounts, create a service account. It needs no roles. Then create a JSON key for it and download the file.</li>
                            <li>In Search Console, open Settings → Users and permissions → Add user. Enter the service account’s email address and choose “Full”.</li>
                            <li>Fill in the two fields below, save, and press “Submit now” to test it.</li>
                        </ol>
                    </details>
                    <div>
                        <Label htmlFor="google_property">Search Console property</Label>
                        <Input id="google_property" value={d.google_property} placeholder={`sc-domain:${setup.host}`} onChange={(e) => form.setData('google_property', e.target.value)} />
                        <p className="mt-1 text-xs text-muted-foreground">
                            Domain property: sc-domain:{setup.host}. URL prefix property: https://{setup.host}/
                        </p>
                        <FieldError message={form.errors.google_property} />
                    </div>
                    <div>
                        <Label htmlFor="google_credentials">Service account key (JSON)</Label>
                        <Textarea
                            id="google_credentials"
                            rows={4}
                            autoComplete="off"
                            spellCheck={false}
                            value={d.google_credentials}
                            placeholder={setup.google_key_set ? 'A key is saved. Paste another one to replace it.' : 'Paste the whole content of the JSON file'}
                            onChange={(e) => form.setData('google_credentials', e.target.value)}
                        />
                        <p className="mt-1 text-xs text-muted-foreground">Stored encrypted and never shown again.</p>
                        <FieldError message={form.errors.google_credentials} />
                    </div>
                    {setup.google_key_set && (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <Badge variant="success">Key is set</Badge>
                            <span className="break-all text-muted-foreground">{setup.google_account}</span>
                            <Button type="button" variant="secondary" onClick={forgetGoogle}>
                                Remove key
                            </Button>
                        </div>
                    )}
                    <p className="text-sm text-muted-foreground">
                        Sitemap:{' '}
                        <a href={setup.sitemap_url} target="_blank" rel="noreferrer" className="break-all font-medium text-primary hover:underline">
                            {setup.sitemap_url}
                        </a>
                    </p>
                </Card>

                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving...' : 'Save settings'}
                </Button>
            </form>

            <form onSubmit={submitNow} className="mb-6 max-w-4xl">
                <Card className="p-6">
                    <h2 className="font-semibold">Submit now</h2>
                    <p className="mt-1 text-sm text-muted-foreground">Sends the chosen pages to Bing and the sitemap to Google, for whichever of the two is switched on above.</p>
                    <div className="mt-4 flex flex-wrap items-end gap-3">
                        <div className="min-w-72">
                            <Label htmlFor="scope">Pages</Label>
                            <NativeSelect id="scope" value={manual.data.scope} onChange={(e) => manual.setData('scope', e.target.value)}>
                                <option value="recent">New or changed in the last 7 days</option>
                                <option value="all">All public pages</option>
                                <option value="url">One page</option>
                            </NativeSelect>
                        </div>
                        {manual.data.scope === 'url' && (
                            <div className="min-w-64 flex-1">
                                <Label htmlFor="url">Page address</Label>
                                <Input id="url" type="url" required value={manual.data.url} placeholder={`https://${setup.host}/blog/...`} onChange={(e) => manual.setData('url', e.target.value)} />
                            </div>
                        )}
                        <Button type="submit" variant="secondary" disabled={manual.processing || !ready || !setup.external_allowed}>
                            <Send className="h-4 w-4" aria-hidden="true" /> Submit now
                        </Button>
                    </div>
                    <FieldError message={manual.errors.scope ?? manual.errors.url} />
                </Card>
            </form>

            <Card className="max-w-4xl p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-semibold">Recent submissions</h2>
                    <NativeSelect
                        aria-label="Filter by status"
                        className="w-auto"
                        value={filter ?? ''}
                        onChange={(e) => router.get('/admin/search-engines', e.target.value ? { status: e.target.value } : {}, { preserveScroll: true, preserveState: true })}
                    >
                        <option value="">All</option>
                        {Object.entries(statuses).map(([value, s]) => (
                            <option key={value} value={value}>
                                {s.label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                {submissions.data.length === 0 ? (
                    <p className="mt-3 text-sm text-muted-foreground">Nothing here yet.</p>
                ) : (
                    <ul className="mt-3 divide-y divide-border">
                        {submissions.data.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-start justify-between gap-2 py-3 text-sm">
                                <span className="min-w-0 flex-1">
                                    <a href={s.url} target="_blank" rel="noreferrer" className="break-all font-medium hover:underline">
                                        {s.url}
                                    </a>
                                    <span className="block text-muted-foreground">
                                        {s.engine === 'google' ? 'Google' : 'Bing'} · {events[s.event]} · {time(s.updated_at)}
                                        {s.http_status !== null && ` · code ${s.http_status}`}
                                    </span>
                                    {s.message && <span className={s.status === 'failed' ? 'block text-destructive' : 'block text-muted-foreground'}>{s.message}</span>}
                                    {s.status === 'pending' && s.attempts > 0 && (
                                        <span className="block text-muted-foreground">
                                            Tried {s.attempts} {s.attempts === 1 ? 'time' : 'times'}. Next try: {time(s.next_attempt_at)}
                                        </span>
                                    )}
                                </span>
                                <Badge variant={statuses[s.status].variant}>{statuses[s.status].label}</Badge>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination links={submissions.links} className="mt-4" />
            </Card>
        </AdminLayout>
    );
}
