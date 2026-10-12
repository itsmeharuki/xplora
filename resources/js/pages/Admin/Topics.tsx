import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
import SearchBar from '@/components/ui/SearchBar';
import AdminLayout from '@/layouts/AdminLayout';
import useDocumentUpload from '@/lib/useDocumentUpload';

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
    document_formats,
    document_max_bytes,
}: {
    topics: TopicRow[];
    document_formats: string[];
    document_max_bytes: number;
    terms: TermOption[];
    filters: { term?: number | null; search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const createForm = useForm({
        term_id: terms[0]?.id ?? 1,
        document: null as File | null,
    });
    const upload = useDocumentUpload(document_max_bytes);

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
                    <CardTitle>Upload a lesson</CardTitle>
                    <p className="mt-2 text-sm text-muted">Your document is read and organized into topic categories. Each category gets a source-based lesson, an extended assessment, and practice minigames.</p>
                    <form
                        onSubmit={async (event) => {
                            event.preventDefault();
                            if (!createForm.data.document || createForm.processing || upload.busy) return;
                            const id = await upload.upload(createForm.data.document);
                            if (!id) return;
                            createForm.transform((data) => ({ term_id: data.term_id, upload_id: id }));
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
                            disabled={upload.busy || createForm.processing}
                        >
                            {terms.map((term) => (
                                <option key={term.id} value={term.id}>
                                    {term.name}
                                </option>
                            ))}
                        </Select>
                        <Input
                            label="Lesson document"
                            type="file"
                            accept={document_formats.map((format) => `.${format}`).join(',')}
                            onChange={(event) => createForm.setData('document', event.target.files?.[0] ?? null)}
                            error={upload.error ?? createForm.errors.document}
                            disabled={upload.busy || createForm.processing}
                        />
                        <p className="text-xs leading-relaxed text-muted">{document_formats.map((format) => format.toUpperCase()).join(', ')} · Up to 5 GB. DOCS files must contain a DOCX Word document. {document_formats.includes('pdf') && 'Use a searchable PDF; scanned pages need text recognition first. '}All categories publish automatically once their lessons, assessments, and games are complete.</p>
                        {upload.progress !== null && <p role="status" className="text-sm text-primary-dark">Uploading: {upload.progress}%</p>}
                        {upload.busy && <Button type="button" variant="secondary" onClick={upload.cancel}>Cancel upload</Button>}
                        <Button type="submit" loading={createForm.processing || upload.busy} disabled={!createForm.data.document || terms.length === 0} block>
                            Upload and prepare lessons
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
