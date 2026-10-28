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
        authoring_mode: 'ai' as 'ai' | 'manual',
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
                    <CardTitle>Create a math topic</CardTitle>
                    <fieldset className="mt-4 grid grid-cols-2 gap-2">
                        <legend className="mb-2 text-sm font-semibold text-ink">Choose how to create content</legend>
                        {(['ai', 'manual'] as const).map((mode) => <label key={mode} className={`cursor-pointer rounded-xl border p-3 text-sm ${createForm.data.authoring_mode === mode ? 'border-primary bg-primary-light' : 'border-line'}`}>
                            <input type="radio" name="authoring_mode" value={mode} checked={createForm.data.authoring_mode === mode} disabled={createForm.processing} onChange={() => createForm.setData('authoring_mode', mode)} className="mr-2 accent-primary" />
                            {mode === 'ai' ? 'AI generation' : 'Manual input'}
                        </label>)}
                    </fieldset>
                    <p className="mt-3 text-sm text-muted">{createForm.data.authoring_mode === 'manual' ? 'Write your own mathematics lesson, quiz questions, flashcards, and matching game. Save drafts and publish when ready.' : 'Enter a mathematics topic and describe what students should learn. AI creates related lessons, an assessment, and practice minigames.'}</p>
                    <form onSubmit={(event) => {
                        event.preventDefault();
                        createForm.post('/admin/topics', { preserveScroll: true });
                    }} className="mt-4 space-y-4" noValidate>
                        <Select
                            label="Term"
                            value={createForm.data.term_id}
                            onChange={(event) => createForm.setData('term_id', Number(event.target.value))}
                            error={createForm.errors.term_id}
                            disabled={createForm.processing}
                        >
                            {terms.map((term) => (
                                <option key={term.id} value={term.id}>
                                    {term.name}
                                </option>
                            ))}
                        </Select>
                        <Input label="Math topic" placeholder="e.g. Linear equations" value={createForm.data.title} onChange={(event) => createForm.setData('title', event.target.value)} error={createForm.errors.title} maxLength={120} disabled={createForm.processing} />
                        <Textarea label="Description" placeholder="e.g. Teach solving one-variable equations with worked examples and word problems for Grade 7." value={createForm.data.short_description} onChange={(event) => createForm.setData('short_description', event.target.value)} error={createForm.errors.short_description} maxLength={500} disabled={createForm.processing} />
                        <p className="text-xs leading-relaxed text-muted">{createForm.data.authoring_mode === 'manual' ? 'Mathematics only. Add 10–20 quiz questions, 10–20 flashcards, and 10–20 matching pairs before publishing.' : 'Mathematics only. Your topic publishes after its lessons, assessment, and games are complete. You can review progress and retry from the topic editor.'}</p>
                        {createForm.errors.authoring_mode && <p role="alert" className="text-sm text-red-600">{createForm.errors.authoring_mode}</p>}
                        <Button type="submit" loading={createForm.processing} disabled={!createForm.data.title.trim() || !createForm.data.short_description.trim() || terms.length === 0} block>{createForm.data.authoring_mode === 'manual' ? 'Create manual topic' : 'Generate topic content'}</Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
