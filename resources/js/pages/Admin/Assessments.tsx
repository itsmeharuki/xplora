import { router } from '@inertiajs/react';
import { useState } from 'react';
import GenerationStatus from '@/components/GenerationStatus';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import SearchBar from '@/components/ui/SearchBar';
import AdminLayout from '@/layouts/AdminLayout';

interface TermGroup {
    id: number;
    name: string;
    assessments: { id: number; title: string; status: string; passing_score: number; questions_count: number;
        questions: { id: number; prompt: string; answer: string | null; explanation: string | null }[] }[];
}

export default function Assessments({ terms, filters }: { terms: TermGroup[]; filters: { search?: string } }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [generating, setGenerating] = useState<number | null>(null);
    const [error, setError] = useState('');
    const prepare = (term: TermGroup) => router.post(`/admin/terms/${term.id}/assessments`, {}, {
        preserveScroll: true,
        onStart: () => { setGenerating(term.id); setError(''); },
        onError: (errors) => setError(errors.questions ?? 'Generation failed. Please retry.'),
        onFinish: () => setGenerating(null),
    });
    return <AdminLayout title="Automatic assessments & final exams">
        <p className="mb-5 text-sm text-muted">Topic assessments are automatic quizzes. Each term has a separate final exam with twice as many questions per topic and more challenging reasoning. It unlocks only when every approved student in the section completes the term.</p>
        <SearchBar className="mb-5 max-w-md" value={search} onChange={setSearch} onSearch={(value) => router.get('/admin/assessments', value ? { search: value } : {}, { preserveState: true })} placeholder="Search terms or exams…" />
        {error && <p role="alert" className="mb-4 text-sm text-red-600">{error}</p>}
        {terms.length === 0 && <p className="text-sm text-muted">No matching terms.</p>}
        <div className="grid gap-4 lg:grid-cols-2">
            {terms.map((term) => <Card key={term.id}>
                <CardTitle>{term.name}</CardTitle>
                <p className="mt-2 text-sm text-muted">Generated automatically from the published topics. No question forms needed.</p>
                {generating === term.id && <GenerationStatus label={`Preparing ${term.name} final exam…`} />}
                {term.assessments.length === 0 && <p className="my-4 text-sm text-muted">The exam will be prepared automatically. You can also prepare it now to preview the questions.</p>}
                <Button className="mt-3" variant="secondary" loading={generating === term.id} disabled={generating !== null} onClick={() => prepare(term)}>Prepare / refresh exam</Button>
                {term.assessments.map((exam) => <div key={exam.id} className="mt-4 border-t border-line pt-4">
                    <div className="flex flex-wrap items-center gap-2"><h3 className="font-bold text-ink">{exam.title}</h3><Badge tone={exam.status === 'published' ? 'green' : 'gray'}>{exam.status}</Badge></div>
                    <p className="mt-1 text-xs text-muted">{exam.questions_count} questions · pass at {exam.passing_score}% · section completion required</p>
                    <details className="mt-3">
                        <summary className="cursor-pointer font-semibold text-primary-dark">Preview generated questions and answers</summary>
                        <ol className="mt-3 max-h-96 space-y-3 overflow-y-auto pr-2">
                            {exam.questions.map((question, index) => <li key={question.id} className="rounded-xl bg-canvas p-3 text-sm">
                                <p className="font-semibold">{index + 1}. {question.prompt}</p>
                                <p className="mt-1 text-primary-dark">Answer: {question.answer}</p>
                                <p className="mt-1 text-xs text-muted">{question.explanation}</p>
                            </li>)}
                        </ol>
                    </details>
                </div>)}
            </Card>)}
        </div>
    </AdminLayout>;
}
