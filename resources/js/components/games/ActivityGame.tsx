import { ArrowsClockwise, Check, Sparkle, Trophy, X } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import MathText from '@/components/MathText';
import Button from '@/components/ui/Button';
import Card from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { GameRound } from '@/types';

interface GameResult {
    score: number;
    total: number;
    percentage: number;
    completed: boolean;
    correct: Record<string, boolean> | boolean[];
}

interface Activity {
    title: string;
    instructions: string | null;
    rounds: GameRound[];
    passing_percentage: number;
}

/**
 * Plays a topic's generated challenge. The server grades every submission —
 * this component only collects the student's answers. Rounds can be
 * arithmetic, true/false or multiple choice, all in one game.
 */
export default function ActivityGame({
    activity,
    submitUrl,
    initialBestScore = 0,
    initiallyCompleted = false,
    onResult,
}: {
    activity: Activity;
    submitUrl: string;
    initialBestScore?: number;
    initiallyCompleted?: boolean;
    onResult?: (topicCompleted: boolean) => void;
}) {
    const [roundIndex, setRoundIndex] = useState(0);
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [selected, setSelected] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [result, setResult] = useState<GameResult | null>(null);
    const [topicCompleted, setTopicCompleted] = useState(initiallyCompleted);
    const [error, setError] = useState<string | null>(null);
    const [attempts, setAttempts] = useState(0);
    const [bestScore, setBestScore] = useState(initialBestScore);

    const rounds = activity.rounds;
    const round = rounds[roundIndex];
    const finished = roundIndex >= rounds.length;

    const shuffledOptions = useMemo(() => {
        if (!round) return [];

        // Keep True/False in a natural order; shuffle the rest.
        if (round.type === 'true_false') return round.options;

        return [...round.options].sort(() => Math.random() - 0.5);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [roundIndex, round?.prompt, round?.type]);

    if (rounds.length === 0) {
        return (
            <Card>
                <p className="text-sm text-muted">This challenge has no rounds configured yet.</p>
            </Card>
        );
    }

    const next = () => {
        if (selected === null || !round) return;

        setAnswers((current) => ({ ...current, [String(round.index)]: selected }));
        setSelected(null);
        setRoundIndex((value) => value + 1);
    };

    const submit = () => {
        setSubmitting(true);
        setError(null);

        postJson<{ result: GameResult; topic_completed: boolean }>(submitUrl, { answers })
            .then((payload) => {
                setResult(payload.result);
                setBestScore((current) => Math.max(current, payload.result.percentage));
                setAttempts((value) => value + 1);
                setTopicCompleted(Boolean(payload.topic_completed));
                onResult?.(Boolean(payload.topic_completed));
            })
            .catch((requestError: Error) => setError(requestError.message))
            .finally(() => setSubmitting(false));
    };

    const retry = () => {
        setRoundIndex(0);
        setAnswers({});
        setSelected(null);
        setResult(null);
    };

    if (result) {
        return (
            <Card className="page-enter">
                <div className="text-center">
                    <div
                        aria-hidden="true"
                        className={cn(
                            'mx-auto flex h-16 w-16 items-center justify-center rounded-full',
                            result.completed ? 'bg-primary-light text-primary-dark' : 'bg-accent/25 text-[#8a6d00]',
                        )}
                    >
                        {result.completed ? <Trophy size={36} /> : <ArrowsClockwise size={36} />}
                    </div>
                    <h3 className="mt-2 text-xl font-bold text-ink">
                        {result.completed ? 'Challenge complete!' : 'Good effort — try again'}
                    </h3>
                    <p className="mt-1 text-sm text-muted">
                        Score: {result.score} / {result.total} ({result.percentage}%)
                        <br />
                        You need {activity.passing_percentage}% to complete this activity.
                    </p>
                    <div className="mx-auto mt-4 max-w-xs">
                        <ProgressBar value={result.percentage} showValue={false} />
                    </div>
                    <p className="mt-2 flex items-center justify-center gap-1 text-sm font-semibold text-primary-dark">
                        Best score: {Math.max(bestScore, result.percentage)}%
                        {topicCompleted && (
                            <>
                                <Check aria-hidden="true" size={14} /> topic complete
                            </>
                        )}
                    </p>

                    {error && (
                        <p role="alert" className="mt-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-2 text-sm font-medium text-red-700">
                            {error}
                        </p>
                    )}

                    <div className="mt-5 flex flex-col justify-center gap-3 sm:flex-row">
                        <Button variant="secondary" onClick={retry}>
                            Play again
                        </Button>
                    </div>
                </div>

                <ol className="mt-6 space-y-2 border-t border-line pt-4">
                    {rounds.map((item) => {
                        const given = answers[String(item.index)];
                        const flags = result.correct as Record<string, boolean | undefined>;
                        const correct = flags[String(item.index)];

                        return (
                            <li key={item.index} className="flex items-start justify-between gap-3 text-sm">
                                <span className="font-medium text-ink">
                                    <MathText text={item.prompt} display="inline" />
                                </span>
                                <span className={cn('shrink-0 font-bold', correct ? 'text-primary-dark' : 'text-red-700')}>
                                    {correct ? <Check aria-hidden="true" size={14} /> : <X aria-hidden="true" size={14} />}{' '}
                                    {given ?? 'no answer'}
                                </span>
                            </li>
                        );
                    })}
                </ol>
            </Card>
        );
    }

    if (finished) {
        return (
            <Card>
                <h3 className="text-lg font-bold text-ink">Ready to submit?</h3>
                <p className="mt-1 text-sm text-muted">
                    {Object.keys(answers).length} of {rounds.length} rounds answered.
                </p>
                {error && (
                    <p role="alert" className="mt-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-2 text-sm font-medium text-red-700">
                        {error}
                    </p>
                )}
                <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                    <Button onClick={submit} loading={submitting}>
                        Submit answers
                    </Button>
                    <Button variant="secondary" onClick={retry}>
                        Start over
                    </Button>
                </div>
            </Card>
        );
    }

    const isBoolean = round.type === 'true_false';
    const isChoice = round.type === 'multiple_choice';
    const gridClass = isBoolean
        ? 'grid-cols-2'
        : isChoice
          ? 'grid-cols-1 sm:grid-cols-2'
          : 'grid-cols-2 sm:grid-cols-4';

    return (
        <Card className="overflow-hidden">
            <div className="flex items-start justify-between gap-3">
                <div className="flex items-start gap-2">
                    <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-[#8a6d00]">
                        <Sparkle size={18} weight="duotone" />
                    </span>
                    <div>
                        <h3 className="text-lg font-bold text-ink">{activity.title}</h3>
                        {activity.instructions && <p className="mt-1 text-sm text-muted">{activity.instructions}</p>}
                    </div>
                </div>
                <span className="shrink-0 rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary-dark">
                    Round {roundIndex + 1}/{rounds.length}
                </span>
            </div>

            <div className="mt-4">
                <ProgressBar value={(roundIndex / rounds.length) * 100} showValue={false} />
            </div>

            <div className="mt-6 text-center page-enter" key={roundIndex}>
                <p className="text-sm font-semibold uppercase tracking-wide text-muted">
                    {isBoolean ? 'True or false?' : isChoice ? 'Choose the answer' : 'Solve'}
                </p>
                <p className="mt-2 text-2xl font-bold tracking-tight text-ink sm:text-3xl">
                    <MathText text={round.prompt} display="auto" />
                </p>

                <div className={cn('mt-6 grid gap-3', gridClass)}>
                    {shuffledOptions.map((option) => {
                        const value = String(option);
                        const active = selected === value;

                        return (
                            <button
                                key={value}
                                type="button"
                                onClick={() => setSelected(value)}
                                aria-pressed={active}
                                className={cn(
                                    'min-h-16 rounded-2xl border px-4 text-lg font-bold transition',
                                    isChoice ? 'text-left' : 'text-center',
                                    active
                                        ? 'border-primary bg-primary-light text-primary-dark ring-2 ring-primary/30'
                                        : 'border-line bg-white text-ink hover:border-primary/50',
                                )}
                            >
                                {isBoolean && (
                                    <span aria-hidden="true" className="mr-2 inline-flex align-middle">
                                        {value === 'True' ? <Check size={20} /> : <X size={20} />}
                                    </span>
                                )}
                                <MathText text={value} display="inline" />
                            </button>
                        );
                    })}
                </div>

                <div className="mt-6 flex flex-col items-center gap-2">
                    <p className="text-sm text-muted" aria-live="polite">
                        {selected !== null ? `Selected: ${selected}` : 'Pick an answer to continue.'}
                    </p>
                    <Button onClick={next} disabled={selected === null}>
                        {roundIndex + 1 === rounds.length ? 'Finish' : 'Next round'}
                    </Button>
                    {attempts > 0 && <p className="text-xs text-muted">Previous best: {bestScore}%</p>}
                </div>
            </div>
        </Card>
    );
}
