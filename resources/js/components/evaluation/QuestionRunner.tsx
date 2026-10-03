import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Button from '@/components/ui/Button';
import Card from '@/components/ui/Card';
import Modal from '@/components/ui/Modal';
import ProgressBar from '@/components/ui/ProgressBar';
import { cn } from '@/lib/utils';
import type { Answers, QuestionPayload } from '@/types';
import QuestionRenderer, { type AnswerValue } from './QuestionRenderer';

/**
 * One-question-at-a-time runner shared by topic evaluations and term
 * assessments. Only answers leave the browser; the server grades them.
 */
export default function QuestionRunner({
    questions,
    answers,
    onChange,
    submitUrl,
    submitLabel = 'Submit answers',
    confirmTitle,
    confirmDescription,
    backHref,
}: {
    questions: QuestionPayload[];
    answers: Answers;
    onChange: (answers: Answers) => void;
    submitUrl: string;
    submitLabel?: string;
    confirmTitle: string;
    confirmDescription: string;
    backHref: string;
}) {
    const [index, setIndex] = useState(0);
    const [confirming, setConfirming] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // One token per page visit: a network retry replays the same attempt
    // instead of creating a duplicate result.
    const clientToken = useRef<string>(crypto.randomUUID());

    const question = questions[index];
    const answeredCount = questions.filter((item) => {
        const value = answers[String(item.id)];

        return value !== null && value !== undefined && value !== '';
    }).length;
    const allAnswered = answeredCount === questions.length;
    const progress = ((index + 1) / questions.length) * 100;

    const setAnswer = (questionId: number, value: AnswerValue) => {
        onChange({ ...answers, [String(questionId)]: value });
    };

    const submit = () => {
        setSubmitting(true);
        setError(null);

        router.post(
            submitUrl,
            {
                answers,
                client_token: clientToken.current,
            },
            {
                onFinish: () => {
                    setSubmitting(false);
                    setConfirming(false);
                },
                onError: () => setError('We could not save your answers. Please try again.'),
            },
        );
    };

    if (questions.length === 0) {
        return (
            <Card>
                <p className="text-sm text-muted">This activity has no published questions yet.</p>
            </Card>
        );
    }

    return (
    <div className="space-y-4">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm font-semibold text-muted">
                    Question {index + 1} of {questions.length}
                </p>
                <p className="text-sm font-semibold text-primary-dark">
                    {answeredCount}/{questions.length} answered
                </p>
            </div>

            <ProgressBar value={progress} showValue={false} />

            <div className="flex flex-wrap gap-1.5" role="tablist" aria-label="Questions">
                {questions.map((item, position) => {
                    const answered = answers[String(item.id)] !== null && answers[String(item.id)] !== undefined && answers[String(item.id)] !== '';

                    return (
                        <button
                            key={item.id}
                            type="button"
                            role="tab"
                            aria-selected={position === index}
                            aria-label={`Go to question ${position + 1}`}
                            onClick={() => setIndex(position)}
                            className={cn(
                                'h-8 w-8 rounded-full text-xs font-bold transition',
                                position === index
                                    ? 'bg-primary-dark text-white'
                                    : answered
                                      ? 'bg-primary-light text-primary-dark'
                                      : 'bg-white text-muted border border-line',
                            )}
                        >
                            {position + 1}
                        </button>
                    );
                })}
            </div>

            <Card key={question.id} className="page-enter">
                <QuestionRenderer
                    question={question}
                    value={(answers[String(question.id)] as AnswerValue) ?? null}
                    onChange={(value) => setAnswer(question.id, value)}
                />
            </Card>

            {error && (
                <p role="alert" className="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                    {error}
                </p>
            )}

            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex gap-3">
                    <Button variant="secondary" onClick={() => setIndex((value) => Math.max(0, value - 1))} disabled={index === 0}>
                        Previous
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={() => setIndex((value) => Math.min(questions.length - 1, value + 1))}
                        disabled={index === questions.length - 1}
                    >
                        Next
                    </Button>
                </div>

                <div className="flex flex-col gap-3 sm:flex-row">
                    <a
                        href={backHref}
                        className="inline-flex min-h-11 items-center justify-center rounded-full px-5 py-2.5 text-sm font-semibold text-muted hover:text-ink"
                    >
                        Save & exit
                    </a>
                    <Button onClick={() => setConfirming(true)} loading={submitting}>
                        {submitLabel}
                    </Button>
                </div>
            </div>

            <Modal
                open={confirming}
                title={confirmTitle}
                description={confirmDescription}
                confirmLabel="Submit"
                busy={submitting}
                onConfirm={submit}
                onCancel={() => setConfirming(false)}
            >
                {!allAnswered && (
                    <p className="rounded-2xl bg-accent/20 px-4 py-3 text-sm font-semibold text-[#8a6d00]">
                        {questions.length - answeredCount} question(s) still unanswered.
                    </p>
                )}
            </Modal>
        </div>
    );
}
