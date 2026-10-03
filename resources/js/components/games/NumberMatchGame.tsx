import { ArrowsClockwise, Check, Trophy, X } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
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

/**
 * Mini-game: match the value that solves each prompt.
 * The server grades every submission — this component only collects answers.
 */
export default function NumberMatchGame({
    activity,
    submitUrl,
    initialBestScore = 0,
    initiallyCompleted = false,
    onResult,
}: {
    activity: {
        title: string;
        instructions: string | null;
        rounds: GameRound[];
        passing_percentage: number;
    };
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

        return [...round.options].sort(() => Math.random() - 0.5);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [roundIndex, round?.prompt]);

    if (rounds.length === 0) {
        return (
            <Card>
                <p className="text-sm text-muted">This game has no rounds configured yet.</p>
            </Card>
        );
    }

    const pick = (option: string | number) => {
        setSelected(String(option));
    };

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
                        {result.completed ? 'Activity complete!' : 'Good effort — try again'}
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
                            Retry
                        </Button>
                    </div>
                </div>

                <ol className="mt-6 space-y-2 border-t border-line pt-4">
                    {rounds.map((item) => {
                        const given = answers[String(item.index)];
                        const flags = result.correct as Record<string, boolean | undefined>;
                        const correct = flags[String(item.index)];

                        return (
                            <li key={item.index} className="flex items-center justify-between gap-3 text-sm">
                                <span className="font-medium text-ink">{item.prompt}</span>
                                <span className={cn('font-bold', correct ? 'text-primary-dark' : 'text-red-700')}>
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

    return (
        <Card>
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h3 className="text-lg font-bold text-ink">{activity.title}</h3>
                    {activity.instructions && <p className="mt-1 text-sm text-muted">{activity.instructions}</p>}
                </div>
                <span className="shrink-0 rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary-dark">
                    Round {roundIndex + 1}/{rounds.length}
                </span>
            </div>

            <div className="mt-4">
                <ProgressBar value={(roundIndex / rounds.length) * 100} showValue={false} />
            </div>

            <div className="mt-6 text-center page-enter" key={roundIndex}>
                <p className="text-sm font-semibold uppercase tracking-wide text-muted">Solve</p>
                <p className="mt-2 text-3xl font-bold tracking-tight text-ink sm:text-4xl">{round.prompt}</p>

                <div className="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {shuffledOptions.map((option) => {
                        const active = selected === String(option);

                        return (
                            <button
                                key={String(option)}
                                type="button"
                                onClick={() => pick(option)}
                                aria-pressed={active}
                                className={cn(
                                    'min-h-16 rounded-2xl border text-xl font-bold transition',
                                    active
                                        ? 'border-primary bg-primary-light text-primary-dark ring-2 ring-primary/30'
                                        : 'border-line bg-white text-ink hover:border-primary/50',
                                )}
                            >
                                {option}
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
                    {attempts > 0 && (
                        <p className="text-xs text-muted">Previous best: {bestScore}%</p>
                    )}
                </div>
            </div>
        </Card>
    );
}
