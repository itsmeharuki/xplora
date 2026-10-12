import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Pagination from '@/components/ui/Pagination';
import ExpandableText from '@/components/ui/ExpandableText';

interface PreviewQuestion {
    id: number;
    prompt: string;
    answer: string | null;
    explanation: string | null;
    type?: string;
    points?: number;
    choices?: { id: number; label: string; is_correct: boolean }[];
}

export default function QuestionPreview({ questions }: { questions: PreviewQuestion[] }) {
    const [page, setPage] = useState(1);
    const lastPage = Math.max(1, Math.ceil(questions.length / 5));
    const currentPage = Math.min(page, lastPage);
    const offset = (currentPage - 1) * 5;

    return (
        <div className="min-w-0">
            {questions.length === 0 ? (
                <p className="rounded-xl border border-dashed border-line bg-canvas p-6 text-sm text-muted">No questions are ready yet. They will appear here when automatic preparation finishes.</p>
            ) : (
                <ol start={offset + 1} className="space-y-3" aria-label="Assessment questions">
                    {questions.slice(offset, offset + 5).map((question, index) => (
                        <li key={question.id} className="rounded-xl border border-line p-4 sm:p-5">
                            <div className="flex items-start gap-3">
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary-light text-sm font-semibold tabular-nums text-primary-dark">{offset + index + 1}</span>
                                <div className="min-w-0 flex-1">
                                    <div className="mb-2 flex flex-wrap gap-2">
                                        {question.type && <Badge tone="gray">{question.type.replaceAll('_', ' ')}</Badge>}
                                        {question.points !== undefined && <span className="text-xs text-muted">{question.points} {question.points === 1 ? 'point' : 'points'}</span>}
                                    </div>
                                    <ExpandableText text={question.prompt} label={`question ${offset + index + 1}`} textClassName="font-semibold text-ink" />
                                    {!!question.choices?.length && <ul className="mt-3 grid gap-2 sm:grid-cols-2">
                                        {question.choices.map((choice) => <li key={choice.id} className="min-w-0 rounded-lg bg-canvas px-3 py-2"><ExpandableText text={choice.label} label="choice" textClassName="text-muted" /></li>)}
                                    </ul>}
                                    <details className="mt-3 text-sm">
                                        <summary className="w-fit cursor-pointer rounded font-semibold text-primary-dark focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary">View answer & explanation</summary>
                                        <div className="mt-3 space-y-2 rounded-lg bg-primary-light p-3 [overflow-wrap:anywhere]">
                                            <ExpandableText text={`Answer: ${question.answer ?? 'Not available'}`} label="answer" textClassName="font-semibold text-primary-dark" />
                                            {question.explanation && <ExpandableText text={question.explanation} label="explanation" textClassName="text-ink" />}
                                        </div>
                                    </details>
                                </div>
                            </div>
                        </li>
                    ))}
                </ol>
            )}
            {!!questions.length && <Pagination current={currentPage} last={lastPage} total={questions.length} noun="questions" onPage={setPage} />}
        </div>
    );
}
