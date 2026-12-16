import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import { Pagination, PaginationLink } from '@/Components/ui/Pagination';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate } from '@/lib/format';
import { Head, router, useForm } from '@inertiajs/react';
import { Trash2, UserPlus } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface UserRow {
    id: number;
    name: string;
    email: string;
    username: string | null;
    verified: boolean;
    roles: string[];
    primary_role: string;
    created_at: string | null;
}

interface Props {
    users: { data: UserRow[]; links: PaginationLink[]; total: number };
    assignable_roles?: string[];
    current_user_id?: number;
    is_super_admin?: boolean;
}

const roleLabels: Record<string, string> = {
    user: 'Member',
    moderator: 'Moderator',
    admin: 'Admin',
    super_admin: 'Super Admin',
};

export default function Users({
    users,
    assignable_roles = ['user', 'moderator', 'admin'],
    current_user_id,
    is_super_admin = false,
}: Props) {
    const [showCreate, setShowCreate] = useState(false);

    const createForm = useForm({
        name: '',
        email: '',
        password: '',
        role: 'moderator',
    });

    const submitCreate = (e: FormEvent) => {
        e.preventDefault();
        createForm.post('/admin/users', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const changeRole = (userId: number, role: string) => {
        router.put(`/admin/users/${userId}/role`, { role }, { preserveScroll: true });
    };

    const deleteUser = (u: UserRow) => {
        if (!window.confirm(`Remove user ${u.name} (${u.email})?`)) return;
        router.delete(`/admin/users/${u.id}`, { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Users & Team" />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Users &amp; Team ({users.total})</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Add team members, assign moderators or admins, and manage user roles.
                    </p>
                </div>
                <Button type="button" onClick={() => setShowCreate((v) => !v)}>
                    <UserPlus className="h-4 w-4" aria-hidden="true" />
                    {showCreate ? 'Close Form' : 'Add Team Member'}
                </Button>
            </div>

            {showCreate && (
                <Card className="mb-6 max-w-2xl p-6">
                    <h2 className="mb-4 text-base font-semibold">Add Team Member / Moderator</h2>
                    <form onSubmit={submitCreate} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="new_user_name">Full name</Label>
                                <Input
                                    id="new_user_name"
                                    required
                                    value={createForm.data.name}
                                    onChange={(e) => createForm.setData('name', e.target.value)}
                                    placeholder="Alex Moderator"
                                />
                                {createForm.errors.name && (
                                    <p className="mt-1 text-xs text-destructive">{createForm.errors.name}</p>
                                )}
                            </div>
                            <div>
                                <Label htmlFor="new_user_email">Email address</Label>
                                <Input
                                    id="new_user_email"
                                    type="email"
                                    required
                                    value={createForm.data.email}
                                    onChange={(e) => createForm.setData('email', e.target.value)}
                                    placeholder="alex@yourcompany.com"
                                />
                                {createForm.errors.email && (
                                    <p className="mt-1 text-xs text-destructive">{createForm.errors.email}</p>
                                )}
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="new_user_password">Temporary password</Label>
                                <Input
                                    id="new_user_password"
                                    type="password"
                                    required
                                    autoComplete="new-password"
                                    value={createForm.data.password}
                                    onChange={(e) => createForm.setData('password', e.target.value)}
                                    placeholder="Min 8 characters"
                                />
                                {createForm.errors.password && (
                                    <p className="mt-1 text-xs text-destructive">{createForm.errors.password}</p>
                                )}
                            </div>
                            <div>
                                <Label htmlFor="new_user_role">Role</Label>
                                <select
                                    id="new_user_role"
                                    value={createForm.data.role}
                                    onChange={(e) => createForm.setData('role', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                >
                                    {assignable_roles.map((r) => (
                                        <option key={r} value={r}>
                                            {roleLabels[r] ?? r}
                                        </option>
                                    ))}
                                </select>
                                {createForm.errors.role && (
                                    <p className="mt-1 text-xs text-destructive">{createForm.errors.role}</p>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-3">
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? 'Adding...' : 'Create Account'}
                            </Button>
                            <Button type="button" variant="secondary" onClick={() => setShowCreate(false)}>
                                Cancel
                            </Button>
                        </div>
                    </form>
                </Card>
            )}

            <Card className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border text-muted-foreground">
                            <th className="p-3 font-medium">Name</th>
                            <th className="p-3 font-medium">Email</th>
                            <th className="p-3 font-medium">Role</th>
                            <th className="p-3 font-medium">Joined</th>
                            <th className="p-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {users.data.map((u) => {
                            const isSelf = u.id === current_user_id;
                            const isTargetSuper = u.roles.includes('super_admin');
                            const canEditRole = !isSelf && (!isTargetSuper || is_super_admin);
                            const canDelete = !isSelf && (!isTargetSuper || is_super_admin) && (!u.roles.includes('admin') || is_super_admin);

                            return (
                                <tr key={u.id}>
                                    <td className="p-3 font-medium">
                                        {u.name}
                                        {u.username && (
                                            <span className="ml-1 text-xs text-muted-foreground">@{u.username}</span>
                                        )}
                                        {isSelf && (
                                            <Badge variant="default" className="ml-2">
                                                You
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="p-3 text-muted-foreground">
                                        {u.email}
                                        {!u.verified && (
                                            <Badge variant="warning" className="ml-2">
                                                Unverified
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="p-3">
                                        {canEditRole ? (
                                            <select
                                                aria-label={`Role for ${u.name}`}
                                                value={u.primary_role}
                                                onChange={(e) => changeRole(u.id, e.target.value)}
                                                className="rounded-md border border-border bg-background px-2.5 py-1 text-xs font-medium"
                                            >
                                                {assignable_roles.map((r) => (
                                                    <option key={r} value={r}>
                                                        {roleLabels[r] ?? r}
                                                    </option>
                                                ))}
                                            </select>
                                        ) : (
                                            <Badge variant="default">{roleLabels[u.primary_role] ?? u.primary_role}</Badge>
                                        )}
                                    </td>
                                    <td className="p-3 text-xs text-muted-foreground">{formatDate(u.created_at)}</td>
                                    <td className="p-3 text-right">
                                        {canDelete ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                aria-label={`Remove ${u.name}`}
                                                onClick={() => deleteUser(u)}
                                                className="text-destructive hover:text-destructive"
                                            >
                                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                                            </Button>
                                        ) : (
                                            <span className="text-xs text-muted-foreground">—</span>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </Card>
            <Pagination links={users.links} className="mt-6" />
        </AdminLayout>
    );
}
