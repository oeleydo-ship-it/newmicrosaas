import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head } from '@inertiajs/react';

interface PaymentRow {
    id: number;
    description: string;
    status: string;
    amount_minor: number;
    currency: string;
    amount_formatted: string;
    paid_at: string | null;
    product: { name: string; slug: string } | null;
    user_email: string | null;
}

interface SubRow {
    id: number;
    plan: string;
    status: string;
    amount_formatted: string;
    user_email: string | null;
    current_period_end: string | null;
}

interface Props {
    payments: { data: PaymentRow[]; links: PaginationLink[]; total: number };
    subscriptions: SubRow[];
}

export default function Payments({ payments, subscriptions }: Props) {
    return (
        <AdminLayout>
            <Head title="Payments & Subscriptions" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Payments & Subscriptions</h1>

            <h2 className="mb-3 text-lg font-semibold">Payments</h2>
            <Card className="mb-8 overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Description</th>
                            <th className="p-3 font-medium">Account</th>
                            <th className="p-3 font-medium">Amount</th>
                            <th className="p-3 font-medium">Status</th>
                            <th className="p-3 font-medium">Paid</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {payments.data.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="p-6 text-center text-muted-foreground">
                                    No payments recorded yet.
                                </td>
                            </tr>
                        ) : (
                            payments.data.map((p) => (
                                <tr key={p.id}>
                                    <td className="p-3 font-medium">{p.description}</td>
                                    <td className="p-3 text-muted-foreground">{p.user_email ?? '—'}</td>
                                    <td className="p-3 font-medium">{p.amount_formatted}</td>
                                    <td className="p-3">
                                        <Badge variant="default">{p.status}</Badge>
                                    </td>
                                    <td className="p-3 text-xs text-muted-foreground">{formatDate(p.paid_at)}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>

            <h2 className="mb-3 text-lg font-semibold">Subscriptions</h2>
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Plan</th>
                            <th className="p-3 font-medium">Account</th>
                            <th className="p-3 font-medium">Amount</th>
                            <th className="p-3 font-medium">Status</th>
                            <th className="p-3 font-medium">Period end</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {subscriptions.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="p-6 text-center text-muted-foreground">
                                    No subscriptions yet.
                                </td>
                            </tr>
                        ) : (
                            subscriptions.map((s) => (
                                <tr key={s.id}>
                                    <td className="p-3 font-medium">{s.plan}</td>
                                    <td className="p-3 text-muted-foreground">{s.user_email ?? '—'}</td>
                                    <td className="p-3">{s.amount_formatted}</td>
                                    <td className="p-3">
                                        <Badge variant={s.status === 'active' ? 'primary' : 'default'}>{s.status}</Badge>
                                    </td>
                                    <td className="p-3 text-xs text-muted-foreground">{formatDate(s.current_period_end)}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>

            <Pagination links={payments.links} className="mt-6" />
        </AdminLayout>
    );
}
