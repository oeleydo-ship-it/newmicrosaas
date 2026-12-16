import { Card } from '@/Components/ui/Card';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head } from '@inertiajs/react';

interface DailyRow {
    date: string;
    views: number;
    unique_visitors: number;
    outbound_clicks: number;
}

interface Props {
    daily: DailyRow[];
    ai_totals: {
        extraction_tokens_in: number;
        extraction_tokens_out: number;
        extraction_cost_micros: number;
        logged_tokens_in: number;
        logged_tokens_out: number;
        logged_cost_micros: number;
    };
}

export default function Analytics({ daily, ai_totals }: Props) {
    const totalTokensIn = ai_totals.extraction_tokens_in + ai_totals.logged_tokens_in;
    const totalTokensOut = ai_totals.extraction_tokens_out + ai_totals.logged_tokens_out;
    const totalCostUsd = (ai_totals.extraction_cost_micros + ai_totals.logged_cost_micros) / 1_000_000;

    return (
        <AdminLayout>
            <Head title="Platform Analytics & AI Usage" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Platform Analytics & AI Usage</h1>

            <div className="mb-6 grid gap-3 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">AI input tokens</p>
                    <p className="mt-1 text-2xl font-semibold">{totalTokensIn.toLocaleString()}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">AI output tokens</p>
                    <p className="mt-1 text-2xl font-semibold">{totalTokensOut.toLocaleString()}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-sm text-muted-foreground">Estimated AI cost</p>
                    <p className="mt-1 text-2xl font-semibold">${totalCostUsd.toFixed(4)}</p>
                </Card>
            </div>

            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Date (UTC)</th>
                            <th className="p-3 font-medium">Views</th>
                            <th className="p-3 font-medium">Unique visitors</th>
                            <th className="p-3 font-medium">Outbound clicks</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {daily.length === 0 ? (
                            <tr>
                                <td colSpan={4} className="p-6 text-center text-muted-foreground">
                                    No daily analytics aggregates recorded yet.
                                </td>
                            </tr>
                        ) : (
                            daily.map((row) => (
                                <tr key={row.date}>
                                    <td className="p-3 font-medium">{row.date}</td>
                                    <td className="p-3">{row.views}</td>
                                    <td className="p-3">{row.unique_visitors}</td>
                                    <td className="p-3">{row.outbound_clicks}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </Card>
        </AdminLayout>
    );
}
