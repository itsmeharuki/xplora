import { router, useForm, usePage } from '@inertiajs/react';
import GenerationStatus from '@/components/GenerationStatus';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input } from '@/components/ui/FormField';
import useContentGeneration from '@/lib/useContentGeneration';
import type { SharedProps } from '@/types';

export interface FinalExamRow {
    section_id: number;
    section: string;
    term_id: number;
    term: string;
    topics_count: number;
    generate_url: string;
    completion: { completed: number; total: number; ready: boolean };
    exam: { id: number; title: string; questions_count: number; passing_score: number; current: boolean } | null;
}

export default function TeacherFinalExams({ rows }: { rows: FinalExamRow[] }) {
    const user = usePage<SharedProps>().props.auth.user;
    const generation = useContentGeneration(`teacher-final-exams:${user?.id}`, () => router.reload({ only: ['final_exams'] }));

    return <section id="final-exams-section" aria-labelledby="final-exams-heading" className="scroll-mt-36">
        <Card>
            <CardTitle id="final-exams-heading">Generate Final Exam</CardTitle>
            <p className="mt-2 text-sm leading-relaxed text-muted">One final exam covers all published topics in a term. Generate it only after every approved student in the section has completed all topics in that term.</p>
            <p className="mt-1 text-xs text-muted">The exam and passing score are shared across sections taking the same term. Each section unlocks it only after completing the term.</p>
            {generation.busy && <div className="mt-4"><GenerationStatus status={generation.status} progress={generation.progress} elapsedSeconds={generation.elapsedSeconds} label="Preparing the final exam…" message={generation.message} /></div>}
            {generation.error && <p role="alert" className="mt-3 text-sm text-red-600">{generation.error}</p>}
            {rows.length === 0 ? <p className="mt-4 text-sm text-muted">Final exams appear here once you have an assigned section and a published term.</p> : <ul className="mt-5 grid gap-4 xl:grid-cols-2">
                {rows.map((row) => <li key={`${row.section_id}-${row.term_id}`} className="min-w-0 rounded-2xl border border-line p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold text-ink break-words">{row.term}</h3>
                        <Badge tone={row.completion.ready ? 'green' : 'gray'}>{row.completion.ready ? 'Section complete' : 'Students still learning'}</Badge>
                    </div>
                    <p className="mt-1 text-sm text-muted">{row.section}</p>
                    <p className="mt-3 text-sm text-ink">{row.completion.completed} / {row.completion.total} students finished all {row.topics_count} topics.</p>
                    {!row.completion.ready && <p className="mt-1 text-xs text-muted">{row.completion.total === 0 ? 'Enroll at least one approved student in this section first.' : 'Generation is locked until every approved student in this section completes all topics in this term.'}</p>}
                    {row.topics_count === 0 && <p className="mt-1 text-xs text-muted">Publish at least one topic to generate the exam.</p>}
                    {row.exam && <p className="mt-3 text-sm text-muted">{row.exam.questions_count} questions · pass at {row.exam.passing_score}% · {!row.completion.ready ? 'Saved exam · section still incomplete' : row.exam.current ? 'Exam ready' : 'Needs updating'}</p>}
                    <Button className="mt-4" disabled={generation.busy || !row.completion.ready || row.topics_count === 0 || row.exam?.current === true} onClick={() => { if (row.completion.ready) void generation.run(row.generate_url); }}>
                        {!row.completion.ready ? 'Complete section first' : row.exam?.current ? 'Final exam ready' : row.exam ? 'Update Final Exam' : 'Generate Final Exam'}
                    </Button>
                    {row.exam && <PassingScore key={`${row.exam.id}:${row.exam.passing_score}`} row={row} />}
                </li>)}
            </ul>}
        </Card>
    </section>;
}

function PassingScore({ row }: { row: FinalExamRow }) {
    const form = useForm({ passing_score: String(row.exam!.passing_score) });
    return <form className="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4" onSubmit={(event) => {
        event.preventDefault();
        form.put(row.generate_url, { preserveScroll: true });
    }}>
        <Input id={`final-score-${row.section_id}-${row.term_id}`} className="w-full sm:max-w-48" label="Passing score (%)" type="number" required min={0} max={100} step={1} value={form.data.passing_score} onChange={(event) => form.setData('passing_score', event.target.value)} error={form.errors.passing_score} />
        <Button type="submit" variant="secondary" loading={form.processing}>Save passing score</Button>
        {form.recentlySuccessful && <p role="status" className="text-sm text-primary-dark">Saved.</p>}
    </form>;
}
