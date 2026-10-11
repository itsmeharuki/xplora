import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import SearchBar from '@/components/ui/SearchBar';
import AdminLayout from '@/layouts/AdminLayout';

interface AssessmentRow {
    id: number;
    title: string;
    status: string;
    passing_score: number;
    questions_count: number;
}

interface TermGroup {
    id: number;
    name: string;
    assessments: AssessmentRow[];
}

export default function Assessments({
    terms,
    filters,
}: {
    terms: TermGroup[];
    filters: { search?: string };
}) {
    const [openFor, setOpenFor] = useState<number | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const createForm = useForm({ title: '', passing_score: 60 });

    const onSearch = (value: string) => {
        setSearch(value);
        router.get('/admin/assessments', value ? { search: value } : {}, { preserveState: true, preserveScroll: true });
    };

    return (
        <AdminLayout title="Term assessments">
            <p className="mb-5 text-sm text-muted">
                Assessments update automatically when published topics or lessons change, with 20 varied questions per topic by default. Students unlock each test by completing every topic in its term.
            </p>

            <SearchBar
                className="mb-5 max-w-md"
                value={search}
                onChange={setSearch}
                onSearch={onSearch}
                placeholder="Search terms or assessments…"
            />

            {terms.length === 0 ? (
                <p className="rounded-2xl border border-dashed border-line bg-canvas px-4 py-8 text-center text-sm text-muted">
                    {filters.search ? 'Nothing matches that search.' : 'No assessments yet.'}
                </p>
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                {terms.map((term) => (
                    <Card key={term.id}>
                        <div className="flex items-center justify-between gap-3">
                            <CardTitle>{term.name}</CardTitle>
                            <Button
                                variant="secondary"
                                onClick={() => setOpenFor((current) => (current === term.id ? null : term.id))}
                            >
                                {openFor === term.id ? 'Close' : '+ New assessment'}
                            </Button>
                        </div>

                        {openFor === term.id && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    createForm.post(`/admin/terms/${term.id}/assessments`, {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            createForm.reset();
                                            setOpenFor(null);
                                        },
                                    });
                                }}
                                className="mt-4 grid gap-3 rounded-2xl bg-canvas p-4 sm:grid-cols-[1fr_auto_auto] sm:items-end"
                                noValidate
                            >
                                <Input
                                    label="Title"
                                    value={createForm.data.title}
                                    onChange={(event) => createForm.setData('title', event.target.value)}
                                    error={createForm.errors.title}
                                />
                                <Input
                                    label="Pass %"
                                    type="number"
                                    min={0}
                                    max={100}
                                    value={createForm.data.passing_score}
                                    onChange={(event) => createForm.setData('passing_score', Number(event.target.value))}
                                    error={createForm.errors.passing_score}
                                />
                                <Button type="submit" loading={createForm.processing}>
                                    Create
                                </Button>
                                {(createForm.errors as Record<string, string | undefined>).questions && (
                                    <p role="alert" className="text-sm font-medium text-red-600 sm:col-span-3">
                                        {(createForm.errors as Record<string, string | undefined>).questions}
                                    </p>
                                )}
                            </form>
                        )}

                        {term.assessments.length === 0 ? (
                            <p className="mt-4 text-sm text-muted">No assessments yet for {term.name}.</p>
                        ) : (
                            <ul className="mt-4 divide-y divide-line">
                                {term.assessments.map((assessment) => (
                                    <AssessmentItem key={assessment.id} assessment={assessment} />
                                ))}
                            </ul>
                        )}
                    </Card>
                ))}
            </div>
            )}
        </AdminLayout>
    );
}

function AssessmentItem({ assessment }: { assessment: AssessmentRow }) {
    const form = useForm({
        title: assessment.title,
        passing_score: assessment.passing_score,
        status: assessment.status,
        rebuild: false,
    });

    return (
        <li className="py-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="font-semibold text-ink">{assessment.title}</p>
                    <p className="text-xs text-muted">
                        {assessment.questions_count} questions · pass at {assessment.passing_score}%
                    </p>
                </div>
                <Badge tone={assessment.status === 'published' ? 'green' : 'gray'}>{assessment.status}</Badge>
            </div>

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/admin/assessments/${assessment.id}`, { preserveScroll: true });
                }}
                className="mt-3 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end"
                noValidate
            >
                <Input
                    label="Title"
                    value={form.data.title}
                    onChange={(event) => form.setData('title', event.target.value)}
                    error={form.errors.title}
                />
                <Input
                    label="Pass %"
                    type="number"
                    min={0}
                    max={100}
                    value={form.data.passing_score}
                    onChange={(event) => form.setData('passing_score', Number(event.target.value))}
                    error={form.errors.passing_score}
                />
                <Select
                    label="Status"
                    value={form.data.status}
                    onChange={(event) => form.setData('status', event.target.value)}
                >
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="archived">Archived</option>
                </Select>
                <Button type="submit" loading={form.processing}>
                    Save
                </Button>
                <label className="flex items-center gap-2 text-xs font-semibold text-muted sm:col-span-4">
                    <input
                        type="checkbox"
                        checked={form.data.rebuild}
                        onChange={(event) => form.setData('rebuild', event.target.checked)}
                    />
                    Regenerate questions from the latest published lessons when saving
                </label>
            </form>
        </li>
    );
}
