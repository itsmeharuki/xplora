import { CheckCircle, XCircle } from '@phosphor-icons/react';
import MathText from '@/components/MathText';
import Card from '@/components/ui/Card';
import { cn } from '@/lib/utils';

export interface ResultAnswer {
    question_id: number;
    prompt: string | null;
    your_answer: string;
    correct_answer: string;
    is_correct: boolean;
    points_earned: number;
    explanation: string | null;
    topic?: string;
}

/**
 * Post-submission review. Correctness always uses an icon and text,
 * never colour alone.
 */
export default function AnswerFeedback({ answers }: { answers: ResultAnswer[] }) {
    if (answers.length === 0) {
        return (
            <Card>
                <p className="text-sm text-muted">No answers recorded for this attempt.</p>
            </Card>
        );
    }

    return (
        <ol className="space-y-4">
            {answers.map((answer, index) => (
                <li key={`${answer.question_id}-${index}`}>
                    <Card>
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <p className="min-w-0 flex-1 basis-56 font-semibold text-ink">
                                <span className="mr-2 text-muted">Q{index + 1}.</span>
                                <MathText
                                    text={answer.prompt ?? 'Question removed since this attempt'}
                                    display="problem"
                                />
                            </p>
                            <span
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-1 rounded-full px-3 py-1 text-xs font-bold',
                                    answer.is_correct ? 'bg-primary-light text-primary-dark' : 'bg-red-50 text-red-700',
                                )}
                            >
                                {answer.is_correct ? (
                                    <>
                                        <CheckCircle aria-hidden="true" size={14} /> Correct
                                    </>
                                ) : (
                                    <>
                                        <XCircle aria-hidden="true" size={14} /> Try again
                                    </>
                                )}
                            </span>
                        </div>

                        <dl className="mt-4 space-y-4 text-sm">
                            <div className="grid gap-2 sm:grid-cols-[8rem_1fr]">
                                <dt className="font-semibold text-muted">Your answer:</dt>
                                <dd className={cn('font-medium', answer.is_correct ? 'text-primary-dark' : 'text-red-700')}>
                                    <MathText text={answer.your_answer} display="inline" />
                                </dd>
                            </div>
                            {!answer.is_correct && (
                                <div className="grid gap-2 sm:grid-cols-[8rem_1fr]">
                                    <dt className="font-semibold text-muted">Correct answer:</dt>
                                    <dd className="font-medium text-primary-dark">
                                        <MathText text={answer.correct_answer} display="inline" />
                                    </dd>
                                </div>
                            )}
                            {answer.explanation && (
                                <div className="rounded-xl border border-primary/15 bg-canvas p-4">
                                    <dt className="mb-3 font-semibold text-primary-dark">Worked solution</dt>
                                    <dd className="leading-7 text-ink">
                                        <MathText text={answer.explanation} display="inline" />
                                    </dd>
                                </div>
                            )}
                            {answer.topic && (
                                <div className="grid gap-2 sm:grid-cols-[8rem_1fr]">
                                    <dt className="font-semibold text-muted">Topic:</dt>
                                    <dd className="text-ink">{answer.topic}</dd>
                                </div>
                            )}
                        </dl>
                    </Card>
                </li>
            ))}
        </ol>
    );
}
