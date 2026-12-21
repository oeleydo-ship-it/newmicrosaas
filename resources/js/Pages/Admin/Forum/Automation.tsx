import { money, useLiveReload } from '@/Components/blog/BlogAdmin';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Pause, Play, Send } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Props {
    automation: {
        enabled: boolean;
        author: string | null;
        me: string | null;
        next_post_at: string | null;
        paused_reason: string | null;
        forum_open: boolean;
        running: boolean;
        failure: string | null;
    };
    settings: {
        threads_per_day: number;
        start_hour: number;
        end_hour: number;
        timezone: string;
        topic_ids: number[];
        news_enabled: boolean;
        guidance: string;
    };
    topics: { id: number; name: string; slug: string }[];
    ai: { provider: string; is_site_ai: boolean; model: string; key_set: boolean; spent: number; budget: number | null };
    threads: { id: number; title: string; slug: string; topic: string | null; comments_count: number; score: number; hidden: boolean; created_at: string | null }[];
    timezones: string[];
}

const hour = (h: number) => `${String(h).padStart(2, '0')}:00`;

export default function ForumAutomation({ automation, settings, topics, ai, threads, timezones }: Props) {
    const [busy, setBusy] = useState(false);
    const form = useForm({ ...settings });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const pageErrors = usePage().props.errors as Record<string, string | undefined>;
    useLiveReload(true, ['automation', 'threads', 'ai'], automation.running ? 5000 : 30000);

    const time = (iso: string) => new Date(iso).toLocaleString(undefined, { timeZone: settings.timezone, dateStyle: 'medium', timeStyle: 'short' });
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const toggle = () => router.put('/admin/forum/automation/toggle', { enabled: !automation.enabled }, options);
    const postNow = () => router.post('/admin/forum/automation/post', {}, options);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/forum/automation', { preserveScroll: true });
    };
    const problem = automation.paused_reason ?? (!automation.forum_open ? 'The forum or new posts are switched off in the forum settings, so nothing is posted.' : null);

    return (
        <AdminLayout>
            <Head title="Automatic forum threads" />
            <Link href="/admin/forum" className="mb-3 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Forum management
            </Link>
            <h1 className="text-2xl font-semibold tracking-tight">Automatic forum threads</h1>
            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                The site AI writes discussion starters and posts them from the account of the Super Admin who turns this on. Readers see an “AI-assisted” label. Replies are left to people.
            </p>

            <Card className="my-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p className="flex items-center gap-2 font-semibold">
                            {automation.enabled ? 'Automatic threads are on' : 'Automatic threads are off'}
                            {automation.running && <Badge variant="primary">Writing a thread</Badge>}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {automation.enabled
                                ? `Posting as ${automation.author ?? 'unknown'}.${automation.next_post_at ? ` Next thread: ${time(automation.next_post_at)} (${settings.timezone}).` : ''}`
                                : `Threads will be posted as ${automation.me ?? 'you'}.`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="secondary" onClick={postNow} disabled={busy || automation.running || !ai.key_set}>
                            <Send className="h-4 w-4" aria-hidden="true" /> Post one now
                        </Button>
                        <Button variant={automation.enabled ? 'secondary' : 'primary'} onClick={toggle} disabled={busy || (!automation.enabled && !ai.key_set)}>
                            {automation.enabled ? <Pause className="h-4 w-4" aria-hidden="true" /> : <Play className="h-4 w-4" aria-hidden="true" />}
                            {automation.enabled ? 'Turn off' : 'Turn on'}
                        </Button>
                    </div>
                </div>
                <FieldError message={pageErrors.enabled} />
                {problem && <p className="mt-3 text-sm text-warning">{problem}</p>}
                {automation.failure && <p className="mt-3 text-sm text-destructive">The last thread was not posted: {automation.failure}</p>}
                <p className="mt-4 border-t border-border pt-4 text-sm text-muted-foreground">
                    AI: {ai.is_site_ai ? 'the site AI' : ai.provider}, model {ai.model}. {!ai.key_set && 'No API key is set. '}
                    Threads cost {money(ai.spent)} this month
                    {ai.budget !== null ? `, within the shared AI budget of ${money(ai.budget)}.` : '. No monthly budget is set.'}{' '}
                    <Link href="/admin/blog/settings" className="font-medium text-primary hover:underline">
                        AI and budget settings
                    </Link>
                </p>
            </Card>

            <form onSubmit={submit}>
                <Card className="mb-6 max-w-4xl p-6">
                    <h2 className="font-semibold">What to post, and when</h2>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="threads_per_day">Threads per day</Label>
                            <Input id="threads_per_day" type="number" min={1} max={6} value={d.threads_per_day} onChange={(e) => form.setData('threads_per_day', Number(e.target.value))} />
                            <p className="mt-1 text-xs text-muted-foreground">1 to 6, spread evenly over the posting hours.</p>
                            <FieldError message={errors.threads_per_day} />
                        </div>
                        <div>
                            <Label htmlFor="timezone">Timezone</Label>
                            <Input id="timezone" list="timezones" value={d.timezone} onChange={(e) => form.setData('timezone', e.target.value)} />
                            <datalist id="timezones">
                                {timezones.map((t) => (
                                    <option key={t} value={t} />
                                ))}
                            </datalist>
                            <FieldError message={errors.timezone} />
                        </div>
                        <div>
                            <Label htmlFor="start_hour">Post from</Label>
                            <NativeSelect id="start_hour" value={d.start_hour} onChange={(e) => form.setData('start_hour', Number(e.target.value))}>
                                {Array.from({ length: 24 }, (_, h) => (
                                    <option key={h} value={h}>
                                        {hour(h)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError message={errors.start_hour} />
                        </div>
                        <div>
                            <Label htmlFor="end_hour">Until</Label>
                            <NativeSelect id="end_hour" value={d.end_hour} onChange={(e) => form.setData('end_hour', Number(e.target.value))}>
                                {Array.from({ length: 24 }, (_, h) => (
                                    <option key={h} value={h + 1}>
                                        {hour(h + 1)}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError message={errors.end_hour} />
                        </div>
                        <fieldset className="sm:col-span-2">
                            <legend className="mb-1.5 text-sm font-medium">Categories</legend>
                            <div className="flex flex-wrap gap-4">
                                {topics.map((t) => (
                                    <label key={t.id} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="h-4 w-4 rounded border-border"
                                            checked={d.topic_ids.includes(t.id)}
                                            onChange={(e) => form.setData('topic_ids', e.target.checked ? [...d.topic_ids, t.id] : d.topic_ids.filter((x) => x !== t.id))}
                                        />
                                        {t.name}
                                    </label>
                                ))}
                            </div>
                            <FieldError message={errors.topic_ids} />
                        </fieldset>
                        <label className="flex items-start gap-3 text-sm sm:col-span-2">
                            <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-border" checked={d.news_enabled} onChange={(e) => form.setData('news_enabled', e.target.checked)} />
                            <span>
                                <span className="font-medium">Include current AI and technology news</span>
                                <span className="block text-muted-foreground">Every other thread is about a current report and links to it. The rest are lasting questions.</span>
                            </span>
                        </label>
                        <div className="sm:col-span-2">
                            <Label htmlFor="guidance">What the threads should be about (optional)</Label>
                            <Textarea
                                id="guidance"
                                rows={3}
                                maxLength={1000}
                                value={d.guidance}
                                placeholder="For example: pricing, first customers and automation for solo founders"
                                onChange={(e) => form.setData('guidance', e.target.value)}
                            />
                            <FieldError message={errors.guidance} />
                        </div>
                    </div>
                    <Button type="submit" className="mt-5" disabled={form.processing}>
                        {form.processing ? 'Saving...' : 'Save settings'}
                    </Button>
                </Card>
            </form>

            <Card className="max-w-4xl p-6">
                <h2 className="font-semibold">Latest automatic threads</h2>
                {threads.length === 0 ? (
                    <p className="mt-3 text-sm text-muted-foreground">None yet. Press “Post one now” to see what they look like.</p>
                ) : (
                    <ul className="mt-3 divide-y divide-border">
                        {threads.map((t) => (
                            <li key={t.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                <span className="min-w-0">
                                    {t.hidden ? (
                                        <span className="font-medium">{t.title}</span>
                                    ) : (
                                        <Link href={`/forum/${t.slug}`} className="font-medium hover:underline">
                                            {t.title}
                                        </Link>
                                    )}
                                    {t.hidden && (
                                        <Badge variant="warning" className="ml-2">
                                            Hidden
                                        </Badge>
                                    )}
                                    <span className="block text-muted-foreground">
                                        t/{t.topic} · {t.created_at && time(t.created_at)}
                                    </span>
                                </span>
                                <span className="text-muted-foreground">
                                    {t.comments_count} {t.comments_count === 1 ? 'reply' : 'replies'} · score {t.score}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}
