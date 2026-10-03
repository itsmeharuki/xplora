import { router } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import AdminLayout from '@/layouts/AdminLayout';

interface UserRow {
    id: number;
    username: string;
    display_name: string | null;
    role: string;
    role_label: string;
    topics_completed: number;
    last_login_at: string | null;
    created_at: string;
}

export default function Users({
    users,
    roles,
    pagination,
}: {
    users: UserRow[];
    roles: { value: string; label: string }[];
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [search, setSearch] = useState('');

    const changeRole = (userId: number, role: string) => {
        router.patch(`/admin/users/${userId}/role`, { role }, { preserveScroll: true });
    };

    return (
        <AdminLayout title="Users">
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle>{pagination.total} accounts</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get('/admin/users', search ? { search } : {}, { preserveState: true });
                        }}
                        className="flex gap-2"
                    >
                        <Input
                            className="w-56"
                            placeholder="Search username"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button type="submit" variant="secondary">
                            Search
                        </Button>
                    </form>
                </div>

                <div className="mt-4 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs uppercase tracking-wide text-muted">
                                <th className="py-2 pr-3">Username</th>
                                <th className="py-2 pr-3">Display name</th>
                                <th className="py-2 pr-3">Role</th>
                                <th className="py-2 pr-3">Topics done</th>
                                <th className="py-2 pr-3">Last seen</th>
                                <th className="py-2">Change role</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {users.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="py-6 text-center text-muted">
                                        No users match that search.
                                    </td>
                                </tr>
                            )}
                            {users.map((user) => (
                                <tr key={user.id}>
                                    <td className="py-3 pr-3 font-semibold text-ink">{user.username}</td>
                                    <td className="py-3 pr-3 text-muted">{user.display_name ?? '—'}</td>
                                    <td className="py-3 pr-3">
                                        <Badge tone={user.role === 'student' ? 'gray' : 'yellow'}>{user.role_label}</Badge>
                                    </td>
                                    <td className="py-3 pr-3 text-muted">{user.topics_completed}</td>
                                    <td className="py-3 pr-3 text-muted">{user.created_at}</td>
                                    <td className="py-3">
                                        <Select
                                            className="w-48"
                                            value={user.role}
                                            onChange={(event) => changeRole(user.id, event.target.value)}
                                            aria-label={`Role for ${user.username}`}
                                        >
                                            {roles.map((role) => (
                                                <option key={role.value} value={role.value}>
                                                    {role.label}
                                                </option>
                                            ))}
                                        </Select>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {pagination.last_page > 1 && (
                    <p className="mt-4 text-sm text-muted">
                        Page {pagination.current_page} of {pagination.last_page}
                    </p>
                )}
            </Card>
        </AdminLayout>
    );
}
