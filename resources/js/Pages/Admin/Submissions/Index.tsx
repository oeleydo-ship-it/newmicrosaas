import { SubmissionStatusBadge } from '@/Components/domain/SubmissionStatusBadge';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { EmptyState } from '@/Components/ui/EmptyState';
import { Input, Label, NativeSelect } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Flags {
    low_confidence: string[];
    unmapped_category: boolean;
    duplicate_suspicion: boolean;
}

interface Row {
    id: number;
    status: string;
    product_name: string;
    domain: string;
    submitter: string | null;
    submitted_at: string | null;
    is_own: boolean;
    flags: Flags;
}

interface Props {
    submissions: { data: Row[]; links: PaginationLink[]; total: number; from: number | null; to: number | null };
    filters: { status: string; from: string; to: string };
    statuses: string[];
}

export function FlagBadges({ flags }: { flags: Flags }) {
    const none = flags.low_confidence.length === 0 && !flags.unmapped_category && !flags.duplicate_suspicion;
    if (none) return <span className="text-xs text-muted-foreground">No flags</span>;
    return (
        <span className="flex flex-wrap gap-1">
            {flags.low_confidence.length > 0 && <Badge variant="warning">Low confidence: {flags.low_confidence.join(', ')}</Badge>}
            {flags.unmapped_category && <Badge variant="warning">Category needs review</Badge>}
            {flags.duplicate_suspicion && <Badge variant="destructive">Possible duplicate</Badge>}
        </span>
    );
}

export default function SubmissionsIndex({ submissions, filters, statuses }: Props) {
    const [status, setStatus] = useState(filters.status);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);

    const apply = (e?: FormEvent) => {
        e?.preventDefault();
        router.get('/admin/submissions', { status, from: from || undefined, to: to || undefined }, { preserveState: true, replace: true });
    };

    return (
        <AdminLayout>
            <Head title="Submissions" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Submissions</h1>

            <form onSubmit={apply} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                <div className="w-44">
                    <Label htmlFor="status">Status</Label>
                    <NativeSelect id="status" value={status} onChange={(e) => setStatus(e.target.value)}>
                        {statuses.map((s) => (
                            <option key={s} value={s}>{s === 'submitted' ? 'Awaiting review' : s.charAt(0).toUpperCase() + s.slice(1)}</option>
                        ))}
                    </NativeSelect>
                </div>
                <div>
                    <Label htmlFor="from">Submitted from</Label>
                    <Input id="from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                </div>
                <div>
                    <Label htmlFor="to">Submitted to</Label>
                    <Input id="to" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                </div>
                <Button type="submit" variant="secondary">Filter</Button>
            </form>

            {submissions.data.length === 0 ? (
                <EmptyState icon={<Inbox className="h-6 w-6" aria-hidden="true" />} title="Nothing here" description={filters.status === 'submitted' ? 'No submissions are waiting for review.' : 'No submissions match these filters.'} />
            ) : (
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">Submissions</caption>
                        <thead className="bg-muted text-xs uppercase text-muted-foreground">
                            <tr>
                                <th scope="col" className="px-4 py-2">Listing</th>
                                <th scope="col" className="px-4 py-2">Status</th>
                                <th scope="col" className="hidden px-4 py-2 md:table-cell">Flags</th>
                                <th scope="col" className="hidden px-4 py-2 lg:table-cell">Submitted</th>
                                <th scope="col" className="px-4 py-2 text-right"><span className="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {submissions.data.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-4 py-3">
                                        <div className="font-medium">{r.product_name}</div>
                                        <div className="text-xs text-muted-foreground">{r.domain} · by {r.submitter ?? 'unknown'}{r.is_own ? ' (you)' : ''}</div>
                                    </td>
                                    <td className="px-4 py-3"><SubmissionStatusBadge status={r.status} /></td>
                                    <td className="hidden px-4 py-3 md:table-cell"><FlagBadges flags={r.flags} /></td>
                                    <td className="hidden px-4 py-3 text-muted-foreground lg:table-cell">{r.submitted_at ? new Date(r.submitted_at).toLocaleString() : ''}</td>
                                    <td className="px-4 py-3 text-right">
                                        <Button asChild size="sm" variant="secondary">
                                            <Link href={`/admin/submissions/${r.id}`} aria-label={`Review ${r.product_name}`}>Review</Link>
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <p className="mt-3 text-sm text-muted-foreground" aria-live="polite">
                {submissions.total > 0 ? `Showing ${submissions.from}-${submissions.to} of ${submissions.total}` : ''}
            </p>
            <Pagination links={submissions.links} className="mt-4" />
        </AdminLayout>
    );
}
