import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select, Textarea } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
import SearchBar from '@/components/ui/SearchBar';
import AdminLayout from '@/layouts/AdminLayout';

interface TopicRow {
    id: number;
    title: string;
    slug: string;
    order: number;
    status: string;
    term: string | null;
    term_id: number;
    questions: number;
}

interface TermOption {
    id: number;
    name: string;
}

export default function Topics({
    topics,
    terms,
    filters,
    pagination,
}: {
    topics: TopicRow[];
    terms: TermOption[];
    filters: { term?: number | null; search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const createForm = useForm({
        term_id: terms[0]?.id ?? 1,
        title: '',
        short_description: '',
        learning_objective: '',
        estimated_minutes: 12,
        order: 1,
        status: 'draft',
    });

    const [search, setSearch] = useState(filters.search ?? '');

    const goToPage = (page: number) => {
        router.get(
            '/admin/topics',
            {
                ...(filters.term ? { term: filters.term } : {}),
                ...(filters.search ? { search: filters.search } : {}),
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const onSearch = (value: string) => {
        setSearch(value);
        router.get(
            '/admin/topics',
            {
                ...(filters.term ? { term: filters.term } : {}),
                ...(value ? { search: value } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Topics">
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2 space-y-4">
                    <Card>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <CardTitle>All topics</CardTitle>
                            <Select
                                className="w-auto"
                                value={filters.term ?? ''}
                                onChange={(event) =>
                                    router.get(
                                        '/admin/topics',
                                        {
                                            ...(event.target.value ? { term: Number(event.target.value) } : {}),
                                            ...(filters.search ? { search: filters.search } : {}),
                                        },
                                        { preserveState: true },
                                    )
                                }
                            >
                                <option value="">All terms</option>
                                {terms.map((term) => (
                                    <option key={term.id} value={term.id}>
                                        {term.name}
                                    </option>
                                ))}
                            </Select>
                        </div>

                        <SearchBar
                            className="mt-4 max-w-md"
                            value={search}
                            onChange={setSearch}
                            onSearch={onSearch}
                            placeholder="Search topics…"
                        />

                        <div className="mt-4 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-line text-xs uppercase tracking-wide text-muted">
                                        <th className="py-2 pr-3">#</th>
                                        <th className="py-2 pr-3">Topic</th>
                                        <th className="py-2 pr-3">Term</th>
                                        <th className="py-2 pr-3">Questions</th>
                                        <th className="py-2 pr-3">Status</th>
                                        <th className="py-2">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {topics.length === 0 && (
                                        <tr>
                                        <td colSpan={6} className="py-6 text-center text-muted">
                                            {filters.search
                                                ? 'No topics match your search.'
                                                : 'No topics yet. Create the first one on the right.'}
                                        </td>
                                        </tr>
                                    )}
                                    {topics.map((topic) => (
                                        <tr key={topic.id}>
                                            <td className="py-3 pr-3 text-muted">{topic.order}</td>
                                            <td className="py-3 pr-3 font-semibold text-ink">{topic.title}</td>
                                            <td className="py-3 pr-3 text-muted">{topic.term}</td>
                                            <td className="py-3 pr-3 text-muted">{topic.questions}</td>
                                            <td className="py-3 pr-3">
                                                <Badge tone={topic.status === 'published' ? 'green' : 'gray'}>
                                                    {topic.status}
                                                </Badge>
                                            </td>
                                            <td className="py-3">
                                                <div className="flex gap-3">
                                                    <Link
                                                        href={`/admin/topics/${topic.id}/edit`}
                                                        className="font-semibold text-primary-dark hover:underline"
                                                    >
                                                        Edit
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/admin/topics/${topic.id}/status`,
                                                                { status: topic.status === 'published' ? 'draft' : 'published' },
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                        className="font-semibold text-muted hover:underline"
                                                    >
                                                        {topic.status === 'published' ? 'Unpublish' : 'Publish'}
                                                    </button>
                                                </div>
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
                            noun="topics"
                            onPage={goToPage}
                        />
                    </Card>
                </div>

                <Card className="h-fit">
                    <CardTitle>Add a topic</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            createForm.transform((data) => ({ ...data, background: true }));
                            createForm.post('/admin/topics', { preserveScroll: true });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Select
                            label="Term"
                            value={createForm.data.term_id}
                            onChange={(event) => createForm.setData('term_id', Number(event.target.value))}
                            error={createForm.errors.term_id}
                        >
                            {terms.map((term) => (
                                <option key={term.id} value={term.id}>
                                    {term.name}
                                </option>
                            ))}
                        </Select>
                        <Input
                            label="Title"
                            placeholder="Quadratic Equations"
                            value={createForm.data.title}
                            onChange={(event) => createForm.setData('title', event.target.value)}
                            error={createForm.errors.title}
                        />
                        <Textarea
                            label="Short description"
                            value={createForm.data.short_description}
                            onChange={(event) => createForm.setData('short_description', event.target.value)}
                            error={createForm.errors.short_description}
                        />
                        <Textarea
                            label="Learning objective"
                            value={createForm.data.learning_objective}
                            onChange={(event) => createForm.setData('learning_objective', event.target.value)}
                            error={createForm.errors.learning_objective}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input
                                label="Est. minutes"
                                type="number"
                                min={1}
                                value={createForm.data.estimated_minutes}
                                onChange={(event) => createForm.setData('estimated_minutes', Number(event.target.value))}
                                error={createForm.errors.estimated_minutes}
                            />
                            <Input
                                label="Order"
                                type="number"
                                min={0}
                                value={createForm.data.order}
                                onChange={(event) => createForm.setData('order', Number(event.target.value))}
                                error={createForm.errors.order}
                            />
                        </div>
                        <Select
                            label="Status"
                            value={createForm.data.status}
                            onChange={(event) => createForm.setData('status', event.target.value)}
                        >
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                        </Select>
                        <Button type="submit" loading={createForm.processing} block>
                            Create topic
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
