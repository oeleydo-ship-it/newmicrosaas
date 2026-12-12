import { Badge, BadgeVariant } from '@/Components/ui/Badge';

const config: Record<string, { label: string; variant: BadgeVariant }> = {
    queued: { label: 'Queued', variant: 'default' },
    processing: { label: 'Analyzing', variant: 'primary' },
    ready: { label: 'Ready to review', variant: 'success' },
    failed: { label: 'Failed', variant: 'destructive' },
    submitted: { label: 'Awaiting review', variant: 'warning' },
    approved: { label: 'Approved', variant: 'success' },
    rejected: { label: 'Not accepted', variant: 'destructive' },
    cancelled: { label: 'Cancelled', variant: 'outline' },
};

export function SubmissionStatusBadge({ status }: { status: string }) {
    const c = config[status] ?? { label: status, variant: 'outline' as BadgeVariant };
    return <Badge variant={c.variant}>{c.label}</Badge>;
}
