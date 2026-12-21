import { BlogHeader, BlogStatus, daysBetween, formatLabels, modeLabels, shiftMonth, wallTime } from '@/Components/blog/BlogAdmin';
import { GenerateDialog } from '@/Components/blog/GenerateDialog';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, NativeSelect } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { cn } from '@/lib/utils';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface Entry {
    id: number;
    kind: 'slot' | 'post';
    origin: string;
    status: string;
    title: string | null;
    keyword?: string | null;
    post_id: number | null;
    slug: string | null;
    at: string;
    generate_at?: string | null;
    publish_at: string | null;
    message?: string | null;
    catch_up?: boolean;
    format?: string | null;
    mode?: string | null;
}

interface Topic {
    id: number;
    title: string;
}

interface Props {
    month: string;
    from: string;
    to: string;
    today: string;
    timezone: string;
    entries: Entry[];
    statuses: { value: string; label: string }[];
    automation: { enabled: boolean; can_manage: boolean };
    backlog: Topic[];
}

const dots: Record<string, string> = {
    planned: 'border border-muted-foreground',
    queued: 'bg-muted-foreground',
    generating: 'bg-primary',
    optimizing: 'bg-primary',
    awaiting_approval: 'bg-warning',
    scheduled: 'bg-foreground',
    published: 'bg-success',
    failed: 'bg-destructive',
    cancelled: 'bg-border',
    missed: 'bg-border',
};

const dayName = (day: string, options: Intl.DateTimeFormatOptions) => new Date(`${day}T00:00:00Z`).toLocaleDateString('en-GB', { ...options, timeZone: 'UTC' });

export default function Calendar({ month, from, to, today, timezone, entries, statuses, automation, backlog }: Props) {
    const [status, setStatus] = useState('');
    const [selected, setSelected] = useState<Entry | null>(null);
    const byDay = useMemo(() => {
        const map: Record<string, Entry[]> = {};
        for (const e of entries) if (!status || e.status === status) (map[e.at.slice(0, 10)] ??= []).push(e);
        return map;
    }, [entries, status]);
    const days = daysBetween(from, to);
    const go = (m?: string) => router.get('/admin/blog/calendar', m ? { month: m } : {}, { preserveState: true, preserveScroll: true });

    const item = (e: Entry) => {
        const label = statuses.find((s) => s.value === e.status)?.label ?? e.status;
        return (
            <button
                key={`${e.kind}-${e.id}`}
                type="button"
                onClick={() => setSelected(e)}
                className="flex w-full items-start gap-1.5 rounded px-1.5 py-1 text-left text-xs hover:bg-muted"
                title={`${label}: ${e.title ?? 'Topic not chosen yet'}`}
            >
                <span className={cn('mt-1 h-2 w-2 shrink-0 rounded-full', dots[e.status])} aria-hidden="true" />
                <span className={cn('min-w-0', ['cancelled', 'missed'].includes(e.status) && 'text-muted-foreground line-through')}>
                    <span className="tabular-nums text-muted-foreground">{e.at.slice(11, 16)}</span> <span className="sr-only">{label}</span>
                    <span className="line-clamp-2 break-words">{e.title ?? 'Topic open'}</span>
                </span>
            </button>
        );
    };

    return (
        <AdminLayout>
            <Head title="Content calendar" />
            <BlogHeader
                title="Content calendar"
                description={`All times are in ${timezone}. Select an entry to change it.`}
                actions={
                    <>
                        {automation.can_manage && (
                            <Button variant="secondary" onClick={() => router.put('/admin/blog/automation/toggle', { enabled: !automation.enabled }, { preserveScroll: true })}>
                                {automation.enabled ? <Pause className="h-4 w-4" aria-hidden="true" /> : <Play className="h-4 w-4" aria-hidden="true" />}
                                {automation.enabled ? 'Pause' : 'Resume'}
                            </Button>
                        )}
                        <GenerateDialog />
                    </>
                }
            />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Button size="icon" variant="secondary" aria-label="Previous month" onClick={() => go(shiftMonth(month, -1))}>
                    <ChevronLeft className="h-4 w-4" />
                </Button>
                <Button size="icon" variant="secondary" aria-label="Next month" onClick={() => go(shiftMonth(month, 1))}>
                    <ChevronRight className="h-4 w-4" />
                </Button>
                <h2 className="px-2 text-lg font-semibold">{dayName(`${month}-01`, { month: 'long', year: 'numeric' })}</h2>
                <Button variant="ghost" onClick={() => go()}>
                    Today
                </Button>
                <NativeSelect aria-label="Status" className="ml-auto w-44" value={status} onChange={(e) => setStatus(e.target.value)}>
                    <option value="">All statuses</option>
                    {statuses.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </NativeSelect>
            </div>

            <Card className="hidden overflow-hidden md:block">
                <div className="grid grid-cols-7 border-b border-border bg-muted/40 text-xs font-medium text-muted-foreground">
                    {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d) => (
                        <div key={d} className="px-2 py-2">
                            {d}
                        </div>
                    ))}
                </div>
                <div className="grid grid-cols-7">
                    {days.map((d) => (
                        <div key={d} className={cn('min-h-28 min-w-0 border-b border-r border-border p-1 [&:nth-child(7n)]:border-r-0', !d.startsWith(month) && 'bg-muted/30')}>
                            <span
                                className={cn(
                                    'inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs',
                                    d === today ? 'bg-primary font-semibold text-primary-foreground' : 'text-muted-foreground',
                                )}
                            >
                                {Number(d.slice(8))}
                            </span>
                            {(byDay[d] ?? []).map(item)}
                        </div>
                    ))}
                </div>
            </Card>
            <div className="space-y-3 md:hidden">
                {days
                    .filter((d) => byDay[d]?.length)
                    .map((d) => (
                        <Card key={d} className="p-3">
                            <h3 className="mb-1 text-sm font-semibold">{dayName(d, { weekday: 'long', day: 'numeric', month: 'short' })}</h3>
                            {byDay[d].map(item)}
                        </Card>
                    ))}
                {!days.some((d) => byDay[d]?.length) && <p className="py-8 text-center text-sm text-muted-foreground">Nothing in this month.</p>}
            </div>
            {selected && <EntryDialog key={`${selected.kind}-${selected.id}`} entry={selected} backlog={backlog} onClose={() => setSelected(null)} />}
        </AdminLayout>
    );
}

function EntryDialog({ entry, backlog, onClose }: { entry: Entry; backlog: Topic[]; onClose: () => void }) {
    const form = useForm({
        generate_at: entry.generate_at ?? '',
        publish_at: entry.publish_at ?? '',
        title: entry.title ?? '',
        keyword: entry.keyword ?? '',
        topic_id: '',
        format: entry.format ?? '',
        mode: entry.mode ?? '',
    });
    const slot = entry.kind === 'slot';
    const planned = slot && entry.status === 'planned';
    const movable = planned || (slot && entry.status === 'scheduled');
    const url = `/admin/blog/schedules/${entry.id}`;
    const options = { preserveScroll: true, onSuccess: onClose };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => (planned ? Object.fromEntries(Object.entries(d).filter(([, v]) => v !== '')) : { publish_at: d.publish_at }) as never);
        form.put(url, options);
    };
    const field = (name: 'title' | 'keyword' | 'generate_at' | 'publish_at', label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
        <div>
            <Label htmlFor={`e-${name}`}>{label}</Label>
            <Input id={`e-${name}`} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} {...props} />
            <FieldError message={form.errors[name]} />
        </div>
    );
    const choice = (name: 'format' | 'mode', label: string, empty: string, values: Record<string, string>) => (
        <div>
            <Label htmlFor={`e-${name}`}>{label}</Label>
            <NativeSelect id={`e-${name}`} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)}>
                <option value="">{empty}</option>
                {Object.entries(values).map(([v, l]) => (
                    <option key={v} value={v}>
                        {l}
                    </option>
                ))}
            </NativeSelect>
        </div>
    );

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle className="pr-6">{entry.title ?? 'Topic not chosen yet'}</DialogTitle>
                        <DialogDescription>
                            {entry.origin === 'auto' ? 'Planned by the automation' : entry.origin === 'editor' ? 'Written by hand' : 'Added by hand'}
                            {entry.catch_up && ', made up for after downtime'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <BlogStatus status={entry.status} />
                        {entry.publish_at && <span className="text-muted-foreground">Publication: {wallTime(entry.publish_at)}</span>}
                    </div>
                    {entry.message && <p className="text-sm text-warning">{entry.message}</p>}
                    {planned && (
                        <>
                            {field('title', 'Topic', { disabled: form.data.topic_id !== '', placeholder: 'Chosen automatically when it is written' })}
                            {backlog.length > 0 && (
                                <div>
                                    <Label htmlFor="e-topic">Or take one from the backlog</Label>
                                    <NativeSelect id="e-topic" value={form.data.topic_id} onChange={(e) => form.setData('topic_id', e.target.value)}>
                                        <option value="">–</option>
                                        {backlog.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.title}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <FieldError message={form.errors.topic_id} />
                                </div>
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {field('keyword', 'Primary keyword')}
                                {choice('format', 'Format', 'As the topic suggests', formatLabels)}
                                {field('generate_at', 'Generate at', { type: 'datetime-local' })}
                                {choice('mode', 'When it is finished', 'As in the settings', modeLabels)}
                            </div>
                        </>
                    )}
                    {movable && field('publish_at', 'Publish at', { type: 'datetime-local' })}
                    <DialogFooter className="flex-wrap">
                        {slot && !['published', 'cancelled', 'missed'].includes(entry.status) && (
                            <Button variant="ghost" className="mr-auto text-destructive" onClick={() => router.delete(url, options)}>
                                {entry.status === 'scheduled' ? 'Cancel publication' : 'Cancel entry'}
                            </Button>
                        )}
                        {entry.post_id && (
                            <Button asChild variant="secondary">
                                <Link href={`/admin/blog/${entry.post_id}/edit`}>Open article</Link>
                            </Button>
                        )}
                        {slot && ['planned', 'failed', 'missed', 'cancelled'].includes(entry.status) && (
                            <Button variant="secondary" onClick={() => router.post(`${url}/start`, {}, options)}>
                                {entry.status === 'failed' ? 'Retry' : 'Generate now'}
                            </Button>
                        )}
                        {movable && (
                            <Button type="submit" disabled={form.processing}>
                                Save
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
