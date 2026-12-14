import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link } from '@inertiajs/react';

interface Props {
    owned_count: number;
    retention_days: number;
}

export default function Settings({ owned_count, retention_days }: Props) {
    return (
        <OwnerLayout>
            <Head title="Owner Settings" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Owner Portal Settings</h1>

            <div className="space-y-4">
                <Card className="p-5">
                    <h2 className="text-base font-semibold">Analytics & privacy</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        You currently manage {owned_count} {owned_count === 1 ? 'product' : 'products'}. Raw analytics events use daily-rotating anonymous visitor hashes (no personal data) and are retained for {retention_days} days before pruning.
                    </p>
                </Card>
                <Card className="p-5">
                    <h2 className="text-base font-semibold">Account & notifications</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Manage your public profile, review notification emails, and account security in your main settings.
                    </p>
                    <div className="mt-3">
                        <Button asChild size="sm" variant="secondary">
                            <Link href="/dashboard/settings">Open account settings</Link>
                        </Button>
                    </div>
                </Card>
            </div>
        </OwnerLayout>
    );
}
