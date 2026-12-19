import { Badge, BadgeVariant } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Label, Textarea } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface Inquiry {
    id: number;
    name: string;
    email: string;
    company: string;
    website: string | null;
    message: string;
    timing: string | null;
    status: string;
    admin_notes: string | null;
    reviewer: string | null;
    reviewed_at: string | null;
    created_at: string | null;
}

interface Props {
    inquiries: { data: Inquiry[]; links: PaginationLink[]; total: number };
    statuses: string[];
    counts: Record<string, number>;
    filter: string | null;
}

const STATUS_VARIANT: Record<string, BadgeVariant> = {
    new: 'primary',
    reviewing: 'warning',
    contacted: 'success',
    closed: 'default',
    spam: 'destructive',
};

const label = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);

/** Only http(s) links become clickable; anything else is shown as text. */
const safeHref = (url: string | null) => (url && /^https?:\/\//i.test(url) ? url : null);

function InquiryCard({ inquiry, statuses }: { inquiry: Inquiry; statuses: string[] }) {
    const form = useForm({ status: inquiry.status, admin_notes: inquiry.admin_notes ?? '' });
    const href = safeHref(inquiry.website);

    const save = (e: FormEvent) => {
        e.preventDefault();
        form.patch(`/admin/sponsorship-inquiries/${inquiry.id}`, { preserveScroll: true });
    };

    return (
        <Card className="p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-base font-semibold">{inquiry.company}</h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {inquiry.name} ·{' '}
                        <a href={`mailto:${inquiry.email}`} className="text-primary hover:underline">
                            {inquiry.email}
                        </a>
                        {href ? (
                            <>
                                {' · '}
                                <a href={href} target="_blank" rel="noopener noreferrer nofollow" className="hover:underline">
                                    {inquiry.website}
                                </a>
                            </>
                        ) : inquiry.website ? (
                            ` · ${inquiry.website}`
                        ) : null}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    <Badge variant={STATUS_VARIANT[inquiry.status] ?? 'default'}>{label(inquiry.status)}</Badge>
                    <span className="text-xs text-muted-foreground">{formatDate(inquiry.created_at)}</span>
                </div>
            </div>

            <p className="mt-3 whitespace-pre-line break-words text-sm text-foreground">{inquiry.message}</p>
            {inquiry.timing && <p className="mt-2 text-xs text-muted-foreground">Preferred timing: {inquiry.timing}</p>}

            <form onSubmit={save} className="mt-4 grid gap-3 border-t border-border pt-4 sm:grid-cols-[180px_1fr_auto] sm:items-end">
                <div>
                    <Label htmlFor={`status-${inquiry.id}`}>Status</Label>
                    <select
                        id={`status-${inquiry.id}`}
                        value={form.data.status}
                        onChange={(e) => form.setData('status', e.target.value)}
                        className="mt-1 h-10 w-full rounded-lg border border-border bg-surface px-3 text-sm"
                    >
                        {statuses.map((s) => (
                            <option key={s} value={s}>
                                {label(s)}
                            </option>
                        ))}
                    </select>
                    <FieldError message={form.errors.status} />
                </div>
                <div>
                    <Label htmlFor={`notes-${inquiry.id}`}>Internal notes</Label>
                    <Textarea
                        id={`notes-${inquiry.id}`}
                        rows={1}
                        maxLength={2000}
                        value={form.data.admin_notes}
                        onChange={(e) => form.setData('admin_notes', e.target.value)}
                        placeholder="Visible to admins only"
                    />
                    <FieldError message={form.errors.admin_notes} />
                </div>
                <Button type="submit" size="md" disabled={form.processing || !form.isDirty}>
                    Save
                </Button>
            </form>
            {inquiry.reviewer && (
                <p className="mt-2 text-[11px] text-muted-foreground">
                    Last updated by {inquiry.reviewer} on {formatDate(inquiry.reviewed_at)}
                </p>
            )}
        </Card>
    );
}

export default function SponsorshipInquiries({ inquiries, statuses, counts, filter }: Props) {
    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    const tabs: { key: string | null; text: string; n: number }[] = [
        { key: null, text: 'All', n: total },
        ...statuses.map((s) => ({ key: s, text: label(s), n: counts[s] ?? 0 })),
    ];

    return (
        <AdminLayout>
            <Head title="Sponsorship inquiries" />
            <h1 className="text-2xl font-semibold tracking-tight">Newsletter sponsorship inquiries</h1>
            <p className="mt-1 text-sm text-muted-foreground">
                Requests from the public sponsorship page. Nothing is sent automatically: reply by email yourself, then record the status here.
            </p>

            <nav className="mt-5 flex flex-wrap gap-2" aria-label="Filter by status">
                {tabs.map((t) => (
                    <Link
                        key={t.text}
                        href={t.key ? `/admin/sponsorship-inquiries?status=${t.key}` : '/admin/sponsorship-inquiries'}
                        preserveScroll
                        aria-current={filter === t.key ? 'page' : undefined}
                        className={`rounded-full border px-3 py-1 text-xs font-medium ${
                            filter === t.key ? 'border-primary bg-primary-soft text-primary' : 'border-border text-muted-foreground hover:bg-muted'
                        }`}
                    >
                        {t.text} <span className="tabular-nums">({t.n})</span>
                    </Link>
                ))}
            </nav>

            <div className="mt-5 space-y-4">
                {inquiries.data.length === 0 ? (
                    <Card className="p-8 text-center text-sm text-muted-foreground">No inquiries{filter ? ` with status “${label(filter)}”` : ' yet'}.</Card>
                ) : (
                    inquiries.data.map((inq) => <InquiryCard key={inq.id} inquiry={inq} statuses={statuses} />)
                )}
            </div>
            <Pagination links={inquiries.links} />
        </AdminLayout>
    );
}
