import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head } from '@inertiajs/react';

interface AuditRow {
    id: number;
    action: string;
    subject_type: string;
    subject_id: number;
    actor: { name: string; email: string } | null;
    meta: Record<string, unknown> | null;
    created_at: string | null;
}

interface ModRow {
    id: number;
    action: string;
    target_type: string;
    target_id: number;
    reason: string | null;
    moderator: { name: string; email: string } | null;
    created_at: string | null;
}

export default function AuditLogs({
    logs,
    moderation_actions,
}: {
    logs: { data: AuditRow[]; links: PaginationLink[]; total: number };
    moderation_actions: ModRow[];
}) {
    return (
        <AdminLayout>
            <Head title="Audit & Moderation Logs" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Audit Logs</h1>

            <Card className="mb-8 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Action</th>
                            <th className="p-3 font-medium">Subject</th>
                            <th className="p-3 font-medium">Actor</th>
                            <th className="p-3 font-medium">Date</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {logs.data.map((l) => (
                            <tr key={l.id}>
                                <td className="p-3">
                                    <Badge variant="default">{l.action}</Badge>
                                </td>
                                <td className="p-3 text-xs">
                                    {l.subject_type} #{l.subject_id}
                                </td>
                                <td className="p-3 text-xs text-muted-foreground">{l.actor?.email ?? 'System'}</td>
                                <td className="p-3 text-xs text-muted-foreground">{formatDate(l.created_at)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
            <Pagination links={logs.links} className="mb-8" />

            <h2 className="mb-3 text-lg font-semibold">Recent Moderation Actions</h2>
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Action</th>
                            <th className="p-3 font-medium">Target</th>
                            <th className="p-3 font-medium">Moderator</th>
                            <th className="p-3 font-medium">Reason</th>
                            <th className="p-3 font-medium">Date</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {moderation_actions.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="p-6 text-center text-muted-foreground">
                                    No moderation actions logged yet.
                                </td>
                            </tr>
                        ) : (
                            moderation_actions.map((m) => (
                                <tr key={m.id}>
                                    <td className="p-3">
                                        <Badge variant="default">{m.action}</Badge>
                                    </td>
                                    <td className="p-3 text-xs">
                                        {m.target_type} #{m.target_id}
                                    </td>
                                    <td className="p-3 text-xs text-muted-foreground">{m.moderator?.email ?? '—'}</td>
                                    <td className="p-3 text-xs text-muted-foreground">{m.reason ?? '—'}</td>
                                    <td className="p-3 text-xs text-muted-foreground">{formatDate(m.created_at)}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>
        </AdminLayout>
    );
}
