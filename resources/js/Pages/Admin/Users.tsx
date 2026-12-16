import { Badge } from '@/Components/ui/Badge';
import { Card } from '@/Components/ui/Card';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head } from '@inertiajs/react';

interface UserRow {
    id: number;
    name: string;
    email: string;
    username: string | null;
    verified: boolean;
    roles: string[];
    created_at: string | null;
}

export default function Users({ users }: { users: { data: UserRow[]; links: PaginationLink[]; total: number } }) {
    return (
        <AdminLayout>
            <Head title="Users" />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Users ({users.total})</h1>
            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Name</th>
                            <th className="p-3 font-medium">Email</th>
                            <th className="p-3 font-medium">Roles</th>
                            <th className="p-3 font-medium">Joined</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {users.data.map((u) => (
                            <tr key={u.id}>
                                <td className="p-3 font-medium">
                                    {u.name}
                                    {u.username && <span className="ml-1 text-xs text-muted-foreground">@{u.username}</span>}
                                </td>
                                <td className="p-3 text-muted-foreground">{u.email}</td>
                                <td className="p-3">
                                    <div className="flex flex-wrap gap-1">
                                        {u.roles.map((r) => (
                                            <Badge key={r} variant="default">
                                                {r}
                                            </Badge>
                                        ))}
                                    </div>
                                </td>
                                <td className="p-3 text-xs text-muted-foreground">{formatDate(u.created_at)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
            <Pagination links={users.links} className="mt-6" />
        </AdminLayout>
    );
}
