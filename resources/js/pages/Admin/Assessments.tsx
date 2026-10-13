import { router, useForm, usePage } from '@inertiajs/react';
import useContentGeneration from '@/lib/useContentGeneration';
import type { SharedProps } from '@/types';
import { useState } from 'react';
import GenerationStatus from '@/components/GenerationStatus';
import QuestionPreview from '@/components/QuestionPreview';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import SearchBar from '@/components/ui/SearchBar';
import { Input } from '@/components/ui/FormField';
import AdminLayout from '@/layouts/AdminLayout';

interface TermGroup {
    id: number;
    name: string;
    assessments: { id: number; title: string; status: string; passing_score: number; questions_count: number;
        questions: { id: number; prompt: string; answer: string | null; explanation: string | null }[] }[];
}

export default function Assessments({ terms, filters }: { terms: TermGroup[]; filters: { search?: string } }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const generation = useContentGeneration(`admin-exams:${usePage<SharedProps>().props.auth.user?.id}`, () => {
        router.reload({ only: ['terms'] });
    });
    const prepare = (term: TermGroup) => { void generation.run(`/generation/terms/${term.id}/exam`); };
    return <AdminLayout title="Automatic assessments & final exams">
        <p className="mb-5 text-sm text-muted">Topic assessments are automatic quizzes. Each term has a separate final exam with twice as many questions per topic and more challenging reasoning. It unlocks only when every approved student in the section completes the term.</p>
        <SearchBar className="mb-5 max-w-md" value={search} onChange={setSearch} onSearch={(value) => router.get('/admin/assessments', value ? { search: value } : {}, { preserveState: true })} placeholder="Search terms or exams…" />
        {generation.busy && <GenerationStatus status={generation.status} progress={generation.progress} elapsedSeconds={generation.elapsedSeconds} label="Preparing the final exam…" message={generation.message} />}
        {generation.error && <p role="alert" className="mb-4 text-sm text-red-600">{generation.error}</p>}
        {terms.length === 0 && <p className="text-sm text-muted">No matching terms.</p>}
        <div className="space-y-5">
            {terms.map((term) => <Card key={term.id}>
                <CardTitle>{term.name}</CardTitle>
                <p className="mt-2 text-sm text-muted">Generated automatically from the published topics. No question forms needed.</p>
                {term.assessments.length === 0 && <p className="my-4 text-sm text-muted">The exam will be prepared automatically. You can also prepare it now to preview the questions.</p>}
                <Button className="mt-3" variant="secondary" disabled={generation.busy} onClick={() => prepare(term)}>Prepare / refresh exam</Button>
                {term.assessments.map((exam) => <div key={exam.id} className="mt-4 border-t border-line pt-4">
                    <div className="flex flex-wrap items-center gap-2"><h3 className="min-w-0 font-semibold text-ink [overflow-wrap:anywhere]">{exam.title}</h3><Badge tone={exam.status === 'published' ? 'green' : 'gray'}>{exam.status}</Badge></div>
                    <p className="mt-1 text-xs text-muted">{exam.questions_count} questions · pass at {exam.passing_score}% · section completion required</p>
                    <PassingScore key={`${exam.id}:${exam.passing_score}`} exam={exam} />
                    <details className="mt-3">
                        <summary className="cursor-pointer font-semibold text-primary-dark">Preview generated questions and answers</summary>
                        <div className="mt-4"><QuestionPreview key={exam.id} questions={exam.questions} /></div>
                    </details>
                </div>)}
            </Card>)}
        </div>
    </AdminLayout>;
}

function PassingScore({ exam }: { exam: TermGroup['assessments'][number] }) {
    const form = useForm({ passing_score: String(exam.passing_score) });
    return <form className="mt-4 flex flex-col items-start gap-3 sm:flex-row sm:items-end" onSubmit={(event) => {
        event.preventDefault();
        form.put(`/admin/assessments/${exam.id}`, { preserveScroll: true });
    }}>
        <Input id={`exam-score-${exam.id}`} label="Passing score (%)" type="number" required min={0} max={100} step={1}
            className="sm:max-w-64" value={form.data.passing_score} onChange={(event) => form.setData('passing_score', event.target.value)} error={form.errors.passing_score} />
        <Button type="submit" loading={form.processing}>Save passing score</Button>
        {form.recentlySuccessful && <p role="status" className="text-sm text-primary-dark">Saved.</p>}
    </form>;
}
