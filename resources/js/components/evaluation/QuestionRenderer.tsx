import { Check, X } from '@phosphor-icons/react';
import MathText from '@/components/MathText';
import { cn } from '@/lib/utils';
import type { QuestionPayload } from '@/types';

export type AnswerValue = string | number | null;

const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

/**
 * Renders one question and reports answer changes upward.
 * Correctness is never computed here — the server grades submissions.
 */
export default function QuestionRenderer({
    question,
    value,
    onChange,
}: {
    question: QuestionPayload;
    value: AnswerValue;
    onChange: (value: AnswerValue) => void;
}) {
    if (question.type === 'multiple_choice') {
        return (
        <fieldset>
            <legend className="mb-4 text-lg font-semibold leading-snug text-ink sm:text-xl">
                <MathText text={question.prompt} display="problem" />
            </legend>
            <div className="grid gap-3">
                    {question.choices.map((choice, position) => {
                        const selected = value === choice.id;

                        return (
                            <label
                                key={choice.id}
                                className={cn(
                                    'flex min-h-14 cursor-pointer focus-within:ring-4 focus-within:ring-primary/25 items-center gap-3 rounded-2xl border px-4 py-3 text-sm font-medium transition',
                                    selected
                                        ? 'border-primary bg-primary-light text-primary-dark ring-2 ring-primary/30'
                                        : 'border-line bg-white text-ink hover:border-primary/50',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={`question-${question.id}`}
                                    className="sr-only"
                                    checked={selected}
                                    onChange={() => onChange(choice.id)}
                                />
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border text-xs font-bold',
                                        selected ? 'border-primary bg-primary text-white' : 'border-line text-muted',
                                    )}
                                >
                                    {selected ? <Check aria-hidden="true" size={16} weight="duotone" /> : LETTERS[position] ?? position + 1}
                                </span>
                                <MathText text={choice.label} className="leading-snug" />
                            </label>
                        );
                    })}
                </div>
            </fieldset>
        );
    }

    if (question.type === 'true_false') {
        return (
        <fieldset>
            <legend className="mb-4 text-lg font-semibold leading-snug text-ink sm:text-xl">
                <MathText text={question.prompt} display="problem" />
            </legend>
            <div className="grid grid-cols-2 gap-3">
                    {[
                        { value: 'true', label: 'True', Icon: Check },
                        { value: 'false', label: 'False', Icon: X },
                    ].map((option) => {
                        const selected = value === option.value;

                        return (
                            <label
                                key={option.value}
                                className={cn(
                                    'flex min-h-20 cursor-pointer focus-within:ring-4 focus-within:ring-primary/25 flex-col items-center justify-center gap-1 rounded-2xl border px-4 py-3 text-sm font-bold transition',
                                    selected
                                        ? 'border-primary bg-primary-light text-primary-dark ring-2 ring-primary/30'
                                        : 'border-line bg-white text-ink hover:border-primary/50',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={`question-${question.id}`}
                                    className="sr-only"
                                    checked={selected}
                                    onChange={() => onChange(option.value)}
                                />
                                <span aria-hidden="true" className="text-2xl">
                                    <option.Icon size={26} weight="duotone" />
                                </span>
                                {option.label}
                            </label>
                        );
                    })}
                </div>
            </fieldset>
        );
    }

    if (question.type === 'numeric') {
        return (
            <div>
                <label htmlFor={`question-${question.id}`} className="mb-4 block text-lg font-semibold leading-snug text-ink sm:text-xl">
                    <MathText text={question.prompt} display="problem" />
                </label>
                <input
                    id={`question-${question.id}`}
                    type="text"
                    inputMode="decimal"
                    autoComplete="off"
                    placeholder="Enter your final answer"
                    value={value === null ? '' : String(value)}
                    onChange={(event) => onChange(event.target.value === '' ? null : event.target.value)}
                    className="w-full rounded-2xl border-2 border-line bg-canvas px-4 py-4 text-center text-2xl font-bold tracking-wide text-ink placeholder:text-lg placeholder:font-normal placeholder:text-muted/60 focus:border-primary focus:bg-white focus:outline-none focus:ring-4 focus:ring-primary/15 sm:max-w-xs sm:text-left"
                />
                <p className="mt-2 text-xs text-muted">Use a minus sign for negative answers and a decimal point for decimals.</p>
            </div>
        );
    }

    return (
        <div>
            <label htmlFor={`question-${question.id}`} className="mb-4 block text-lg font-semibold leading-snug text-ink sm:text-xl">
                <MathText text={question.prompt} display="problem" />
            </label>
            <input
                id={`question-${question.id}`}
                type="text"
                autoComplete="off"
                placeholder="Your answer"
                value={value === null ? '' : String(value)}
                onChange={(event) => onChange(event.target.value === '' ? null : event.target.value)}
                className="w-full rounded-2xl border-2 border-line bg-canvas px-4 py-4 text-lg font-semibold text-ink placeholder:font-normal placeholder:text-muted/60 focus:border-primary focus:bg-white focus:outline-none focus:ring-4 focus:ring-primary/15 sm:max-w-md"
            />
        </div>
    );
}
