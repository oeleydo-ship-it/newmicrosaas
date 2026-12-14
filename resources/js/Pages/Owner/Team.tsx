import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { EmptyState } from '@/Components/ui/EmptyState';
import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link } from '@inertiajs/react';
import { Users } from 'lucide-react';

interface Member {
    id: number;
    role: string;
    user_id: number;
    name: string;
    username: string | null;
    product: { id: number; name: string; slug: string };
}

interface Props {
    products: { id: number; name: string; slug: string }[];
    members: Member[];
}

export default function Team({ members }: Props) {
    return (
        <OwnerLayout>
            <Head title="Owner Team" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Verified Team Members</h1>

            {members.length === 0 ? (
                <EmptyState
                    icon={<Users className="h-6 w-6" aria-hidden="true" />}
                    title="No team members yet"
                    description="Verified owners for your products appear here."
                />
            ) : (
                <Card className="divide-y divide-border">
                    {members.map((m) => (
                        <div key={m.id} className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                            <div>
                                {m.username ? (
                                    <Link href={`/u/${m.username}`} className="font-semibold hover:underline">
                                        {m.name}
                                    </Link>
                                ) : (
                                    <span className="font-semibold">{m.name}</span>
                                )}
                                <p className="text-xs text-muted-foreground">{m.product.name}</p>
                            </div>
                            <Badge variant="default">{m.role}</Badge>
                        </div>
                    ))}
                </Card>
            )}
        </OwnerLayout>
    );
}
