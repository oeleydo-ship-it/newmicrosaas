import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

interface SettingRow {
    key: string;
    value: unknown;
    is_secret: boolean;
    is_public: boolean;
}

interface Props {
    settings_rows?: SettingRow[];
    flags?: {
        maintenance_mode: boolean;
        monetization_enabled: boolean;
        ai_search_enabled: boolean;
        launch_timezone: string;
        analytics_retention_days: number;
    };
}

export default function Settings({ settings_rows = [], flags }: Props) {
    const form = useForm({
        maintenance_mode: flags?.maintenance_mode ?? false,
        monetization_enabled: flags?.monetization_enabled ?? false,
        ai_search_enabled: flags?.ai_search_enabled ?? true,
        launch_timezone: flags?.launch_timezone ?? 'America/Los_Angeles',
        analytics_retention_days: flags?.analytics_retention_days ?? 90,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/settings', { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Platform Settings" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Platform Settings</h1>

            <Card className="mb-8 max-w-2xl p-6">
                <form onSubmit={submit} className="space-y-4">
                    <label className="flex items-center gap-3">
                        <input
                            type="checkbox"
                            checked={form.data.maintenance_mode}
                            onChange={(e) => form.setData('maintenance_mode', e.target.checked)}
                        />
                        <span className="text-sm font-medium">Maintenance mode (admins stay allowed)</span>
                    </label>

                    <label className="flex items-center gap-3">
                        <input
                            type="checkbox"
                            checked={form.data.monetization_enabled}
                            onChange={(e) => form.setData('monetization_enabled', e.target.checked)}
                        />
                        <span className="text-sm font-medium">Enable monetization & sponsored placements</span>
                    </label>

                    <label className="flex items-center gap-3">
                        <input
                            type="checkbox"
                            checked={form.data.ai_search_enabled}
                            onChange={(e) => form.setData('ai_search_enabled', e.target.checked)}
                        />
                        <span className="text-sm font-medium">Enable AI natural-language search</span>
                    </label>

                    <div>
                        <Label htmlFor="launch_timezone">Launch timezone</Label>
                        <Input
                            id="launch_timezone"
                            value={form.data.launch_timezone}
                            onChange={(e) => form.setData('launch_timezone', e.target.value)}
                        />
                    </div>

                    <div>
                        <Label htmlFor="analytics_retention_days">Analytics raw event retention (days)</Label>
                        <Input
                            id="analytics_retention_days"
                            type="number"
                            min={7}
                            max={730}
                            value={form.data.analytics_retention_days}
                            onChange={(e) => form.setData('analytics_retention_days', Number(e.target.value))}
                        />
                    </div>

                    <Button type="submit" disabled={form.processing}>
                        Save settings
                    </Button>
                </form>
            </Card>

            {settings_rows.length > 0 && (
                <Card className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-border text-muted-foreground">
                                <th className="p-3 font-medium">Key</th>
                                <th className="p-3 font-medium">Value</th>
                                <th className="p-3 font-medium">Visibility</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {settings_rows.map((r) => (
                                <tr key={r.key}>
                                    <td className="p-3 font-mono text-xs">{r.key}</td>
                                    <td className="p-3 font-mono text-xs">
                                        {r.is_secret ? '••••••••' : JSON.stringify(r.value)}
                                    </td>
                                    <td className="p-3">
                                        <Badge variant="default">
                                            {r.is_secret ? 'Secret (masked)' : r.is_public ? 'Public' : 'Internal'}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            )}
        </AdminLayout>
    );
}
