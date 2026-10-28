import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Button from '@/components/ui/Button';
import { Input, Select, Textarea } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
import ExpandableText from '@/components/ui/ExpandableText';

export interface ManualQuestion {
    id: number; type: string; prompt: string; explanation: string | null; points: number;
    status: string; correct_answer: string | null;
    choices: { label: string; value: string; is_correct: boolean }[];
}
interface QuestionData {
    type: string; prompt: string; explanation: string; points: number; status: string;
    correct_answer: string; in_evaluation: boolean;
    choices: { label: string; value: string; is_correct: boolean }[];
}
const blank = (status: string): QuestionData => ({ type: 'multiple_choice', prompt: '', explanation: '', points: 1,
    status, correct_answer: '', in_evaluation: true,
    choices: Array.from({ length: 4 }, (_, index) => ({ label: '', value: '', is_correct: index === 0 })) });

export default function ManualQuizEditor({ topicId, status, questions }: { topicId: number; status: string; questions: ManualQuestion[] }) {
    const form = useForm<QuestionData>(blank(status));
    const [editingId, setEditingId] = useState<number | null>(null);
    const [page, setPage] = useState(1);
    const [deletingId, setDeletingId] = useState<number | null>(null);
    const [deleteError, setDeleteError] = useState('');
    const errors = form.errors as Record<string, string>;
    const last = Math.max(1, Math.ceil(questions.length / 5));
    const currentPage = Math.min(page, last);
    const reset = () => { const data = blank(status); form.setDefaults(data); form.setData(data); form.clearErrors(); setEditingId(null); };
    const edit = (question: ManualQuestion) => {
        if (form.isDirty && !window.confirm('Discard the unsaved question changes?')) return;
        const data = { ...blank(status), ...question, explanation: question.explanation ?? '',
            correct_answer: question.correct_answer ?? '', in_evaluation: true };
        form.setDefaults(data); form.setData(data); form.clearErrors(); setEditingId(question.id);
        document.getElementById('manual-quiz-form')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    };
    const remove = (question: ManualQuestion) => {
        if (!window.confirm('Delete this question? Previous attempt snapshots are preserved.')) return;
        setDeletingId(question.id); setDeleteError('');
        router.delete(`/admin/questions/${question.id}`, { preserveScroll: true,
            onError: (messages) => setDeleteError(Object.values(messages)[0] ?? 'Could not delete the question.'),
            onSuccess: () => { if (editingId === question.id) reset(); }, onFinish: () => setDeletingId(null) });
    };
    return <section className="mt-6 border-t border-line pt-6" aria-label="Manual quiz editor">
        <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="font-semibold text-ink">Your quiz questions</h3><span className="text-sm text-muted">{questions.length}/20 saved · Minimum 10 to publish</span></div>
        <p className="mt-2 text-sm text-muted">Enter math problems, select the correct answer, and explain the solution. Drafts can contain fewer than 10 questions.</p>
        {deleteError && <p role="alert" className="mt-3 text-sm text-red-600">{deleteError}</p>}
        <ol start={(currentPage - 1) * 5 + 1} className="mt-4 space-y-3">
            {questions.slice((currentPage - 1) * 5, currentPage * 5).map((question, index) => <li key={question.id} className="rounded-xl border border-line p-4">
                <p className="mb-2 text-xs text-muted">Question {(currentPage - 1) * 5 + index + 1} · {question.type.replaceAll('_', ' ')}</p>
                <ExpandableText text={question.prompt} label="question" />
                <div className="mt-3 flex gap-2"><Button variant="secondary" disabled={form.processing || deletingId !== null} onClick={() => edit(question)}>Edit</Button><Button variant="ghost" loading={deletingId === question.id} disabled={form.processing || deletingId !== null} onClick={() => remove(question)}>Delete</Button></div>
            </li>)}
        </ol>
        {questions.length > 0 && <Pagination current={currentPage} last={last} total={questions.length} noun="questions" onPage={setPage} />}
        <form id="manual-quiz-form" className="mt-5 space-y-4 rounded-xl bg-canvas p-4" noValidate onSubmit={(event) => {
            event.preventDefault();
            form.transform((data) => ({ ...data, choices: data.type === 'multiple_choice' ? data.choices.map((choice) => ({ ...choice, value: choice.label })) : undefined,
                correct_answer: data.type === 'multiple_choice' ? null : data.correct_answer }));
            const options = { preserveScroll: true, onSuccess: () => { if (editingId === null) setPage(Math.ceil((questions.length + 1) / 5)); reset(); } };
            editingId === null ? form.post(`/admin/topics/${topicId}/questions`, options) : form.put(`/admin/questions/${editingId}`, options);
        }}>
            <h3 className="font-semibold text-ink">{editingId === null ? 'Add a question' : 'Edit question'}</h3>
            <Select label="Question type" value={form.data.type} disabled={form.processing} error={errors.type} onChange={(event) => {
                form.setData('type', event.target.value); form.setData('correct_answer', event.target.value === 'true_false' ? 'true' : '');
            }}><option value="multiple_choice">Multiple choice</option><option value="numeric">Numeric answer</option><option value="true_false">True or false</option></Select>
            <Textarea label="Math question" placeholder="e.g. Solve 3x + 6 = 18." value={form.data.prompt} error={errors.prompt} maxLength={1000} disabled={form.processing} onChange={(event) => form.setData('prompt', event.target.value)} />
            {form.data.type === 'multiple_choice' ? <fieldset className="space-y-3"><legend className="mb-2 text-sm font-semibold text-ink">Four choices · Select one correct answer</legend>
                {form.data.choices.map((choice, index) => <div key={index} className="flex items-start gap-3"><label className="mt-7 shrink-0"><input type="radio" name={`correct-choice-${topicId}`} aria-label={`Choice ${index + 1} is correct`} checked={choice.is_correct} disabled={form.processing} onChange={() => form.setData('choices', form.data.choices.map((item, itemIndex) => ({ ...item, is_correct: index === itemIndex })))} className="accent-primary" /></label><div className="min-w-0 flex-1"><Input label={`Choice ${String.fromCharCode(65 + index)}`} value={choice.label} error={errors[`choices.${index}.label`]} maxLength={200} disabled={form.processing} onChange={(event) => form.setData('choices', form.data.choices.map((item, itemIndex) => itemIndex === index ? { ...item, label: event.target.value } : item))} /></div></div>)}
                {errors.choices && <p role="alert" className="text-sm text-red-600">{errors.choices}</p>}
            </fieldset> : form.data.type === 'numeric' ? <Input label="Correct numeric answer" placeholder="e.g. 4 or 0.75" value={form.data.correct_answer} error={errors.correct_answer} disabled={form.processing} onChange={(event) => form.setData('correct_answer', event.target.value)} /> : <Select label="Correct answer" value={form.data.correct_answer} error={errors.correct_answer} disabled={form.processing} onChange={(event) => form.setData('correct_answer', event.target.value)}><option value="true">True</option><option value="false">False</option></Select>}
            <Textarea label="Solution and explanation" placeholder="Show the calculation or reasoning that proves the answer." value={form.data.explanation} error={errors.explanation} maxLength={1000} disabled={form.processing} onChange={(event) => form.setData('explanation', event.target.value)} />
            <Input label="Points" type="number" min={1} max={100} value={form.data.points} error={errors.points} disabled={form.processing} onChange={(event) => form.setData('points', Number(event.target.value))} />
            <div className="flex flex-wrap gap-2"><Button type="submit" loading={form.processing} disabled={editingId === null && questions.length >= 20}>{editingId === null ? 'Save question' : 'Save changes'}</Button>{editingId !== null && <Button variant="secondary" disabled={form.processing} onClick={() => { if (!form.isDirty || window.confirm('Discard unsaved question changes?')) reset(); }}>Cancel edit</Button>}</div>
        </form>
    </section>;
}
