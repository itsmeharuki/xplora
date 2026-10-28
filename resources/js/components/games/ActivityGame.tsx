import { ArrowsClockwise, ArrowRight, Check, Sparkle, Star, Trophy, X } from '@phosphor-icons/react';
import { useMemo, useRef, useState } from 'react';
import MathText from '@/components/MathText';
import Button from '@/components/ui/Button';
import Card from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { GameRound } from '@/types';
import MemoryQuest from './MemoryQuest';
import ArcadeSurvival from './ArcadeSurvival';

export interface GameResult {
    score: number; total: number; percentage: number; completed: boolean;
    correct: Record<string, boolean> | boolean[];
}
interface Activity {
    title: string; instructions: string | null; rounds: GameRound[]; passing_percentage: number;
    flashcards?: { card_id: number; term: string; definition: string; hint: string }[];
    boards?: { round_indexes: number[]; tiles: string[] }[];
    revision?: string;
}

export interface ActivityGameProps {
    activity: Activity; submitUrl: string; checkUrl?: string; initialBestScore?: number; initiallyCompleted?: boolean;
    onResult?: (topicCompleted: boolean, activityCompleted: boolean) => void;
}

export default function ActivityGame(props: ActivityGameProps) {
    const [mode, setMode] = useState<'arcade' | 'memory'>('arcade');
    if (props.activity.boards?.length && props.checkUrl && props.activity.revision) {
        return mode === 'arcade'
            ? <ArcadeSurvival {...props} onMemoryTrail={() => setMode('memory')} />
            : <div className="space-y-3"><Button variant="secondary" onClick={() => setMode('arcade')}>Back to arcade</Button><MemoryQuest {...props} /></div>;
    }

    return <LegacyActivityGame {...props} />;
}

/** A touch and keyboard accessible matching board. Only the server awards a score. */
function LegacyActivityGame({ activity, submitUrl, initialBestScore = 0, initiallyCompleted = false, onResult }: {
    activity: Activity; submitUrl: string; initialBestScore?: number; initiallyCompleted?: boolean;
    onResult?: (topicCompleted: boolean, activityCompleted: boolean) => void;
}) {
    const [page, setPage] = useState(0);
    const [mode, setMode] = useState<'flashcards' | 'matching'>(activity.flashcards?.length ? 'flashcards' : 'matching');
    const [cardIndex, setCardIndex] = useState(0);
    const [flipped, setFlipped] = useState(false);
    const [selectedClue, setSelectedClue] = useState<number | null>(null);
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const [result, setResult] = useState<GameResult | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [bestScore, setBestScore] = useState(initialBestScore);
    const [announcement, setAnnouncement] = useState('Select a clue, then connect an answer tile.');
    const inFlight = useRef(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const rounds = activity.rounds;
    const pages = Math.ceil(rounds.length / 3);
    const visible = rounds.slice(page * 3, page * 3 + 3);
    const tiles = useMemo(() => {
        const values = [...new Set(rounds.slice(page * 3, page * 3 + 3).flatMap((round) => round.options.map(String)))];
        for (let index = values.length - 1; index > 0; index--) {
            const other = Math.floor(Math.random() * (index + 1));
            [values[index], values[other]] = [values[other], values[index]];
        }
        return values;
    }, [rounds, page]);
    const linked = rounds.filter((round) => answers[String(round.index)] !== undefined).length;
    const boardComplete = visible.every((round) => answers[String(round.index)] !== undefined);
    const current = visible.find((round) => round.index === selectedClue);

    const connect = (round: GameRound, value: string) => {
        if (!round.options.map(String).includes(value)) {
            setAnnouncement('That tile belongs to another clue. Try a different connection.');
            return;
        }
        setAnswers((previous) => ({ ...previous, [String(round.index)]: value }));
        const next = visible.find((item) => item.index !== round.index && answers[String(item.index)] === undefined);
        setSelectedClue(next?.index ?? null);
        setAnnouncement('Tile connected! You can change any connection before checking your constellation.');
    };
    const changeBoard = (next: number) => {
        setPage(next);
        setSelectedClue(null);
        setAnnouncement('New constellation board. Select a clue to begin.');
        heading.current?.focus();
    };
    const submit = async () => {
        if (inFlight.current || linked !== rounds.length) return;
        inFlight.current = true;
        setSubmitting(true);
        setError(null);
        try {
            const payload = await postJson<{ result: GameResult; topic_completed: boolean }>(submitUrl, { answers });
            setResult(payload.result);
            setBestScore((previous) => Math.max(previous, payload.result.percentage));
            onResult?.(Boolean(payload.topic_completed), payload.result.completed);
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not check your constellation. Please try again.');
        } finally {
            inFlight.current = false;
            setSubmitting(false);
        }
    };
    const retry = () => {
        setAnswers({}); setResult(null); setError(null); setPage(0); setSelectedClue(null);
        setAnnouncement('A fresh constellation! Select a clue to begin.');
    };

    if (!rounds.length) return <Card><p className="text-muted">Your constellation is being prepared. Check back soon.</p></Card>;

    if (mode === 'flashcards' && activity.flashcards?.length) {
        const card = activity.flashcards[cardIndex];
        const changeCard = (index: number) => { setCardIndex(index); setFlipped(false); };
        return <Card>
            <h3 className="text-xl font-semibold">Flashcard deck</h3>
            <p className="mt-2 text-sm text-muted">Card {cardIndex + 1} of {activity.flashcards.length}. Recall the concept, then flip to check.</p>
            <button type="button" aria-pressed={flipped} aria-label={flipped ? 'Show term' : 'Reveal definition'} onClick={() => setFlipped(!flipped)}
                className="mt-5 flex min-h-64 w-full flex-col items-center justify-center gap-4 rounded-2xl border border-primary/30 bg-primary-light/40 p-6 text-center focus-visible:ring-4 focus-visible:ring-primary/30 [overflow-wrap:anywhere]">
                <span className="text-xs font-semibold uppercase tracking-wider text-muted">{flipped ? 'Definition' : 'Term'}</span>
                <MathText text={flipped ? card.definition : card.term} display="inline" className="text-xl font-semibold" />
                <span className="text-sm text-muted">{flipped ? 'Tap to show the term' : card.hint}</span>
            </button>
            <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                <Button variant="secondary" disabled={cardIndex === 0} onClick={() => changeCard(cardIndex - 1)}>Previous card</Button>
                {cardIndex < activity.flashcards.length - 1
                    ? <Button onClick={() => changeCard(cardIndex + 1)}>Next card</Button>
                    : <Button onClick={() => setMode('matching')}>Play matching game</Button>}
            </div>
            <Button className="mt-4" variant="secondary" onClick={() => setMode('matching')}>Go to matching practice</Button>
        </Card>;
    }

    if (result) return <Card className="relative overflow-hidden">
        <div className="constellation-celebration text-center">
            <Trophy size={54} weight="duotone" className="mx-auto text-primary-dark" aria-hidden="true" />
            <h3 className="mt-3 text-2xl font-bold">{result.completed ? 'Your constellation is shining!' : 'Keep exploring those connections'}</h3>
            <p className="mt-2 text-muted">{result.score} of {result.total} connections correct · {result.percentage}%</p>
            <p className="mt-1 text-sm text-muted">Goal: {activity.passing_percentage}% · Your best: {bestScore}%</p>
            <div className="mx-auto mt-5 max-w-sm"><ProgressBar value={result.percentage} showValue={false} /></div>
            <Button className="mt-5" onClick={retry}><ArrowsClockwise size={18} /> Play again</Button>
        </div>
        <ol className="mt-6 grid gap-3 sm:grid-cols-2">
            {rounds.map((round) => {
                const correct = (result.correct as Record<string, boolean>)[String(round.index)];
                return <li key={round.index} className={cn('min-w-0 rounded-2xl border p-4', correct ? 'border-primary/20 bg-primary-light/30' : 'border-amber-200 bg-amber-50')}>
                    <p className="mb-2 flex items-center gap-2 text-sm font-bold">{correct ? <Check size={18} aria-hidden="true" /> : <X size={18} aria-hidden="true" />}{correct ? 'Connected!' : 'Explore again'}</p>
                    <MathText text={round.prompt} display="inline" />
                    <p className="mt-2 text-sm">Your tile: <MathText text={answers[String(round.index)]} display="inline" /></p>
                </li>;
            })}
        </ol>
    </Card>;

    return <Card className="overflow-hidden border-primary/20 !p-0">
        {!!activity.flashcards?.length && <div className="p-4"><Button variant="secondary" onClick={() => setMode('flashcards')}>Review flashcards</Button></div>}
        <div className="constellation-header px-5 py-6 text-white sm:px-7">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-emerald-200"><Sparkle size={18} weight="fill" aria-hidden="true" /> Math playground</p>
                    <h3 ref={heading} tabIndex={-1} className="mt-2 text-2xl font-bold text-white outline-none">Connect the constellation</h3>
                    <p className="mt-1 max-w-xl text-sm text-emerald-100">{activity.title}</p>
                </div>
                <span className="rounded-full bg-white/15 px-3 py-2 text-xs font-bold">{linked}/{rounds.length} linked</span>
            </div>
            <div aria-hidden="true" className="mt-5 flex items-center gap-2">
                {visible.map((round, index) => <FragmentStar key={round.index} filled={answers[String(round.index)] !== undefined} last={index === visible.length - 1} />)}
            </div>
            <p className="mt-4 text-sm text-emerald-100">Tap a clue, then an answer tile. Or drag a tile onto its clue. Tiles can be reused.</p>
        </div>
        <div className="grid gap-5 p-4 sm:p-6 lg:grid-cols-[1.1fr_1fr]">
            <div>
                <p className="mb-3 text-xs font-bold uppercase tracking-wider text-muted">1. Choose a clue · Board {page + 1}/{pages}</p>
                <div className="grid gap-3">
                    {visible.map((round, index) => {
                        const value = answers[String(round.index)];
                        return <button key={round.index} type="button" disabled={submitting}
                            aria-pressed={selectedClue === round.index} aria-label={'Clue ' + (page * 3 + index + 1) + ': ' + round.prompt}
                            onClick={() => setSelectedClue(round.index)}
                            onDragOver={(event) => { if (!submitting) event.preventDefault(); }}
                            onDrop={(event) => { event.preventDefault(); if (!submitting) connect(round, event.dataTransfer.getData('text/plain')); }}
                            className={cn('min-w-0 rounded-2xl border-2 p-4 text-left transition motion-safe:hover:-translate-y-0.5', selectedClue === round.index ? 'border-primary bg-primary-light/40 ring-4 ring-primary/10' : 'border-line bg-white hover:border-primary/40')}>
                            <span className="mb-2 block text-xs font-bold uppercase tracking-wider text-muted">Star {page * 3 + index + 1}</span>
                            <MathText text={round.prompt} display="inline" className="text-base font-medium" />
                            <span className={cn('mt-3 flex min-h-11 items-center gap-2 rounded-xl border border-dashed px-3 py-2 text-sm', value !== undefined ? 'border-primary/40 bg-primary-light text-primary-dark' : 'border-line bg-canvas text-muted')}>
                                {value !== undefined ? <><Sparkle size={16} className="shrink-0" aria-hidden="true" /><MathText text={value} display="inline" /></> : 'Connect a tile here'}
                            </span>
                        </button>;
                    })}
                </div>
            </div>
            <div className="min-w-0 rounded-2xl bg-canvas p-4">
                <p className="mb-3 text-xs font-bold uppercase tracking-wider text-muted">2. Pick an answer tile</p>
                {current && <div className="mb-4 rounded-xl bg-primary-light/50 p-3 text-sm" aria-live="polite"><span className="mb-1 block font-bold text-primary-dark">Connecting star {rounds.findIndex((round) => round.index === current.index) + 1}</span><MathText text={current.prompt} display="inline" /></div>}
                <div className="grid grid-cols-2 gap-2">
                    {tiles.map((tile) => <button key={tile} type="button" draggable={!submitting} disabled={submitting}
                        onDragStart={(event) => event.dataTransfer.setData('text/plain', tile)}
                        onClick={() => current ? connect(current, tile) : setAnnouncement('Select a clue first, then choose its answer tile.')}
                        className="min-h-14 min-w-0 rounded-xl border border-primary/20 bg-white px-3 py-3 text-base font-semibold shadow-sm transition motion-safe:hover:-translate-y-1 hover:border-primary focus-visible:ring-4 focus-visible:ring-primary/20">
                        <MathText text={tile} display="inline" />
                    </button>)}
                </div>
                <p role="status" className="mt-4 min-h-12 text-sm leading-relaxed text-muted">{announcement}</p>
                {(initiallyCompleted || bestScore > 0) && <p className="mt-3 text-xs font-semibold text-primary-dark">Personal best: {bestScore}%{initiallyCompleted ? ' · Activity completed' : ''}</p>}
            </div>
        </div>
        <div className="border-t border-line px-4 py-4 sm:px-6">
            {error && <p role="alert" className="mb-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
            <div className="flex flex-wrap justify-between gap-3">
                <Button variant="secondary" disabled={page === 0 || submitting} onClick={() => changeBoard(page - 1)}>Previous board</Button>
                {page < pages - 1
                    ? <Button disabled={!boardComplete || submitting} onClick={() => changeBoard(page + 1)}>Next constellation <ArrowRight size={18} className="shrink-0" aria-hidden="true" /></Button>
                    : <Button disabled={linked !== rounds.length} loading={submitting} onClick={submit}>Light up my constellation <Sparkle size={18} className="shrink-0" aria-hidden="true" /></Button>}
            </div>
        </div>
    </Card>;
}

function FragmentStar({ filled, last }: { filled: boolean; last: boolean }) {
    return <><Star size={34} weight={filled ? 'fill' : 'regular'} className={cn('shrink-0 transition', filled ? 'text-yellow-300 motion-safe:animate-pulse' : 'text-white/40')} />{!last && <span className={cn('h-0.5 max-w-24 flex-1 transition-colors', filled ? 'bg-yellow-300' : 'bg-white/20')} />}</>;
}
