import { Badge, BadgeVariant } from '@/Components/ui/Badge';

const variants: Record<string, BadgeVariant> = {
    published: 'success',
    pending: 'warning',
    draft: 'default',
    rejected: 'destructive',
    suspended: 'destructive',
};

export function StatusBadge({ status }: { status: string }) {
    return <Badge variant={variants[status] ?? 'outline'} className="capitalize">{status}</Badge>;
}
