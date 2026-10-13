import { Calculator, PencilSimple, X } from '@phosphor-icons/react';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import Modal from '@/components/ui/Modal';
import ProgressBar from '@/components/ui/ProgressBar';
import { cn } from '@/lib/utils';
import type { Answers, QuestionPayload } from '@/types';
import DrawingPad from './DrawingPad';
import QuestionRenderer, { type AnswerValue } from './QuestionRenderer';

/**
 * One-question-at-a-time runner shared by topic evaluations and term
 * assessments. Only answers leave the browser; the server grades them.
 *
 * The layout is split down the middle on wide screens: the question sits on
 * the left and a notes/drawing panel stays pinned on the right, so students
 * can work out a solution without losing sight of what they are answering.
 * Nothing drawn on the panel is submitted.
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
    const [scratchOpen, setScratchOpen] = useState(true);
    const [scratch, setScratch] = useState<Record<string, string>>({});
    const [working, setWorking] = useState<Record<string, string>>({});
    // One token per page visit: a network retry replays the same attempt
    // instead of creating a duplicate result.
    const clientToken = useRef<string>(crypto.randomUUID());

    const question = questions[index];
    const answeredCount = questions.filter((item) => {
        const value = answers[String(item.id)];

        return value !== null && value !== undefined && value !== '';
    }).length;
    const allAnswered = answeredCount === questions.length;
    const progress = questions.length ? (answeredCount / questions.length) * 100 : 0;

    // Arrow keys move between questions when the student is not typing.
    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;

            if (confirming || (target && (['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'A'].includes(target.tagName) || target.isContentEditable))) return;

            if (event.key === 'ArrowRight') {
                setIndex((value) => Math.min(questions.length - 1, value + 1));
            }

            if (event.key === 'ArrowLeft') {
                setIndex((value) => Math.max(0, value - 1));
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [questions.length, confirming]);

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
            <div className="math-workspace-banner flex items-center gap-4 rounded-2xl border border-primary/20 p-5">
                <Calculator size={32} weight="duotone" className="shrink-0 text-primary-dark" aria-hidden="true" />
                <div><h2 className="font-bold text-primary-dark">Your math workspace</h2><p className="text-sm text-muted">Read the problem. Work through the steps. Check your answer.</p></div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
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
                    const answered =
                        answers[String(item.id)] !== null &&
                        answers[String(item.id)] !== undefined &&
                        answers[String(item.id)] !== '';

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

            <div className={cn('grid gap-4 lg:items-start', scratchOpen && 'lg:grid-cols-2')}>
                <Card key={question.id} className="page-enter min-w-0">
                    <div className="mb-3 flex items-center justify-end">
                        <button
                            type="button"
                            onClick={() => setScratchOpen((value) => !value)}
                            aria-pressed={scratchOpen}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-bold transition',
                                scratchOpen
                                    ? 'border-primary bg-primary-light text-primary-dark'
                                    : 'border-line bg-white text-muted hover:border-primary/50',
                            )}
                        >
                            {scratchOpen ? <X size={14} weight="duotone" /> : <PencilSimple size={14} weight="duotone" />}
                            {scratchOpen ? 'Hide notes' : 'Notes'}
                        </button>
                    </div>

                    <QuestionRenderer
                        question={question}
                        value={(answers[String(question.id)] as AnswerValue) ?? null}
                        onChange={(value) => setAnswer(question.id, value)}
                    />
                </Card>

                {scratchOpen && (
                    <Card className="page-enter min-w-0 lg:sticky lg:top-6">
                        <div className="mb-3">
                            <CardTitle>Notes &amp; solutions</CardTitle>
                            <p className="mt-0.5 text-sm text-muted">
                                Work it out here — only your answer to the question is submitted.
                            </p>
                        </div>
                        <label htmlFor={`working-${question.id}`} className="mb-2 block text-sm font-semibold text-ink">My solution steps</label>
                        <textarea id={`working-${question.id}`} value={working[String(question.id)] ?? ''}
                            onChange={(event) => setWorking((current) => ({ ...current, [String(question.id)]: event.target.value }))}
                            rows={4} placeholder={'1. Write the given values\n2. Apply the rule or formula\n3. Check the result'}
                            className="solution-paper mb-4 w-full resize-y rounded-xl border border-line px-4 py-3 font-math text-base leading-8 focus:outline-primary" />
                        <DrawingPad
                            key={question.id}
                            value={scratch[String(question.id)] ?? null}
                            onChange={(url) =>
                                setScratch((current) => ({ ...current, [String(question.id)]: url }))
                            }
                            height={360}
                            ariaLabel="Notes and working-out drawing area"
                        />
                    </Card>
                )}
            </div>

            {error && (
                <p role="alert" className="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">
                    {error}
                </p>
            )}

            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex gap-3">
                    <Button
                        variant="secondary"
                        onClick={() => setIndex((value) => Math.max(0, value - 1))}
                        disabled={index === 0}
                    >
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
                        Exit without submitting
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
