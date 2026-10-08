import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select, Textarea } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
import SearchBar from '@/components/ui/SearchBar';
import AdminLayout from '@/layouts/AdminLayout';

interface TermRow {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    order: number;
    status: string;
    topics_count: number;
    has_assessment: boolean;
}

const emptyForm = { name: '', description: '', order: 1, status: 'draft' };

export default function Terms({
    terms,
    filters,
    pagination,
}: {
    terms: TermRow[];
    filters: { search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const onSearch = (value: string) => {
        setSearch(value);
        router.get('/admin/terms', value ? { search: value } : {}, { preserveState: true, preserveScroll: true });
    };

    const createForm = useForm({ ...emptyForm });
    const updateForm = useForm({ ...emptyForm });

    const startEdit = (term: TermRow) => {
        setEditingId(term.id);
        updateForm.setData({
            name: term.name,
            description: term.description ?? '',
            order: term.order,
            status: term.status,
        });
        updateForm.clearErrors();
    };

    return (
        <AdminLayout title="Terms">
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2">
                    <Card>
                        <CardTitle>Academic terms</CardTitle>
                        <SearchBar
                            className="mt-4"
                            value={search}
                            onChange={setSearch}
                            onSearch={onSearch}
                            placeholder="Search terms…"
                        />
                        <div className="mt-4 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-line text-xs uppercase tracking-wide text-muted">
                                        <th className="py-2 pr-3">Order</th>
                                        <th className="py-2 pr-3">Name</th>
                                        <th className="py-2 pr-3">Topics</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {terms.length === 0 && (
                                        <tr>
                                            <td colSpan={5} className="py-6 text-center text-muted">
                                                {filters.search ? 'No terms match your search.' : 'No terms yet.'}
                                            </td>
                                        </tr>
                                    )}
                                    {terms.map((term) => (
                                        <tr key={term.id}>
                                            <td className="py-3 pr-3 text-muted">{term.order}</td>
                                            <td className="py-3 pr-3 font-semibold text-ink">{term.name}</td>
                                            <td className="py-3 pr-3 text-muted">{term.topics_count}</td>
                                            <td className="py-3 pr-3">
                                                <Badge tone={term.status === 'published' ? 'green' : 'gray'}>
                                                    {term.status}
                                                </Badge>
                                            </td>
                                            <td className="py-3">
                                                <button
                                                    type="button"
                                                    onClick={() => startEdit(term)}
                                                    className="font-semibold text-primary-dark hover:underline"
                                                >
                                                    Edit
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            current={pagination.current_page}
                            last={pagination.last_page}
                            total={pagination.total}
                            noun="terms"
                            onPage={(page) =>
                                router.get(
                                    '/admin/terms',
                                    {
                                        ...(filters.search ? { search: filters.search } : {}),
                                        page,
                                    },
                                    { preserveState: true, preserveScroll: true },
                                )
                            }
                        />
                    </Card>

                    {editingId !== null && (
                        <Card className="mt-4 page-enter">
                            <CardTitle>Update term</CardTitle>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    updateForm.put(`/admin/terms/${editingId}`, {
                                        preserveScroll: true,
                                        onSuccess: () => setEditingId(null),
                                    });
                                }}
                                className="mt-4 space-y-4"
                                noValidate
                            >
                                <Input
                                    label="Name"
                                    value={updateForm.data.name}
                                    onChange={(event) => updateForm.setData('name', event.target.value)}
                                    error={updateForm.errors.name}
                                />
                                <Textarea
                                    label="Description"
                                    value={updateForm.data.description}
                                    onChange={(event) => updateForm.setData('description', event.target.value)}
                                    error={updateForm.errors.description}
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Input
                                        label="Order"
                                        type="number"
                                        min={0}
                                        value={updateForm.data.order}
                                        onChange={(event) => updateForm.setData('order', Number(event.target.value))}
                                        error={updateForm.errors.order}
                                    />
                                    <Select
                                        label="Status"
                                        value={updateForm.data.status}
                                        onChange={(event) => updateForm.setData('status', event.target.value)}
                                        error={updateForm.errors.status}
                                    >
                                        <option value="draft">Draft</option>
                                        <option value="published">Published</option>
                                        <option value="archived">Archived</option>
                                    </Select>
                                </div>
                                <div className="flex gap-3">
                                    <Button type="submit" loading={updateForm.processing}>
                                        Save changes
                                    </Button>
                                    <Button variant="ghost" onClick={() => setEditingId(null)}>
                                        Cancel
                                    </Button>
                                </div>
                            </form>
                        </Card>
                    )}
                </div>

                <Card className="h-fit">
                    <CardTitle>Add a term</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            createForm.post('/admin/terms', {
                                preserveScroll: true,
                                onSuccess: () => createForm.reset(),
                            });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Name"
                            placeholder="Term 4"
                            value={createForm.data.name}
                            onChange={(event) => createForm.setData('name', event.target.value)}
                            error={createForm.errors.name}
                        />
                        <Textarea
                            label="Description"
                            value={createForm.data.description}
                            onChange={(event) => createForm.setData('description', event.target.value)}
                            error={createForm.errors.description}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input
                                label="Order"
                                type="number"
                                min={0}
                                value={createForm.data.order}
                                onChange={(event) => createForm.setData('order', Number(event.target.value))}
                                error={createForm.errors.order}
                            />
                            <Select
                                label="Status"
                                value={createForm.data.status}
                                onChange={(event) => createForm.setData('status', event.target.value)}
                            >
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                            </Select>
                        </div>
                        <Button type="submit" loading={createForm.processing} block>
                            Create term
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
