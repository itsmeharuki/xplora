import { ArrowLeft, ArrowRight, ArrowsClockwise, Check, Compass, Fire, Flag, Leaf, Lightning, Lock, Sparkle, Star, Trophy } from '@phosphor-icons/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import MathText from '@/components/MathText';
import Button from '@/components/ui/Button';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { ActivityGameProps, GameResult } from './ActivityGame';

type Tile = { id: string; kind: 'trail' | 'energy'; text: string; round?: number };
const places = ['Fernwood clearing', 'Firefly river', 'Moonlit canopy', 'Starlight summit'];

function shuffled<T>(items: T[]): T[] {
    const next = [...items];
    for (let i = next.length - 1; i > 0; i--) {
        const other = Math.floor(Math.random() * (i + 1));
        [next[i], next[other]] = [next[other], next[i]];
    }
    return next;
}

export default function MemoryQuest({ activity, submitUrl, checkUrl, initiallyCompleted = false, initialBestScore = 0, onResult }: ActivityGameProps) {
    const [screen, setScreen] = useState<'map' | 'board' | 'deck' | 'done'>('map');
    const [page, setPage] = useState(0);
    const [run, setRun] = useState(0);
    const [turned, setTurned] = useState<string[]>([]);
    const [matched, setMatched] = useState<Record<string, boolean>>({});
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [feedback, setFeedback] = useState('Find a trail card and its matching energy card. Remember where they hide!');
    const [explanation, setExplanation] = useState('');
    const [retryTurn, setRetryTurn] = useState(false);
    const [busy, setBusy] = useState<'move' | 'save' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [streak, setStreak] = useState(0);
    const [bestStreak, setBestStreak] = useState(0);
    const [turns, setTurns] = useState(0);
    const [points, setPoints] = useState(0);
    const [result, setResult] = useState<GameResult | null>(null);
    const [cardIndex, setCardIndex] = useState(0);
    const [showCard, setShowCard] = useState(false);
    const lock = useRef(false);
    const title = useRef<HTMLHeadingElement>(null);
    const boards = activity.boards ?? [];
    const board = boards[page];
    const stars = Object.keys(answers).length;
    const boardComplete = board?.round_indexes.every((index) => answers[String(index)] !== undefined) ?? false;
    const tiles = useMemo<Tile[]>(() => {
        if (!board) return [];
        return shuffled([
            ...board.round_indexes.map((index) => ({ id: 'trail-' + index, kind: 'trail' as const, round: index, text: activity.rounds.find((round) => round.index === index)?.prompt ?? '' })),
            ...board.tiles.map((text, index) => ({ id: 'energy-' + page + '-' + index, kind: 'energy' as const, text })),
        ]);
    }, [board, activity.rounds, page, run]);

    useEffect(() => { title.current?.focus(); }, [screen, page]);

    const enter = (index: number) => {
        if (busy) return;
        setPage(index); setTurned([]); setRetryTurn(false); setExplanation(''); setError(null);
        setFeedback('Find a trail card and its matching energy card. Remember where they hide!');
        setScreen('board');
    };

    const reveal = async (tile: Tile) => {
        if (lock.current || retryTurn || matched[tile.id] || turned.includes(tile.id)) return;
        setError(null);
        setExplanation('');
        if (turned.length === 0) {
            setTurned([tile.id]);
            setFeedback(tile.kind === 'trail' ? 'Trail discovered! Find the energy card that belongs with it.' : 'Energy found! Remember its value and find the matching trail.');
            return;
        }
        const first = tiles.find((item) => item.id === turned[0]);
        if (!first) return;
        setTurned([first.id, tile.id]);
        setTurns((value) => value + 1);
        if (first.kind === tile.kind) {
            setFeedback('These are the same kind of card. Every pair needs one trail and one energy card.');
            setRetryTurn(true);
            return;
        }
        const clue = first.kind === 'trail' ? first : tile;
        const energy = first.kind === 'energy' ? first : tile;
        lock.current = true;
        setBusy('move');
        setFeedback('Checking the connection…');
        try {
            const response = await postJson<{ correct: boolean; explanation: string | null }>(checkUrl!, {
                round: clue.round, answer: energy.text, revision: activity.revision,
            });
            if (response.correct) {
                const nextStreak = streak + 1;
                setAnswers((previous) => ({ ...previous, [String(clue.round)]: energy.text }));
                setMatched((previous) => ({ ...previous, [first.id]: true, [tile.id]: true }));
                setStreak(nextStreak);
                setBestStreak((previous) => Math.max(previous, nextStreak));
                setPoints((previous) => previous + 10 + Math.min(nextStreak - 1, 4) * 5);
                setFeedback(nextStreak > 1 ? 'Combo ×' + nextStreak + '! Another star restored.' : 'A match! You restored a star.');
                setExplanation(response.explanation ?? '');
                setTurned([]);
            } else {
                setStreak(0);
                setFeedback('Not this pair yet. Remember these cards, then try another connection. Your collected stars are safe.');
                setExplanation('');
                setRetryTurn(true);
            }
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Connection interrupted. Your matches are still here.');
            setTurned([]);
            setFeedback('Your stars are safe. Flip the pair again when you are ready.');
        } finally {
            lock.current = false;
            setBusy(null);
        }
    };

    const finish = async () => {
        if (lock.current || stars !== activity.rounds.length) return;
        lock.current = true;
        setBusy('save'); setError(null);
        try {
            const payload = await postJson<{ result: GameResult; topic_completed: boolean }>(submitUrl, { answers });
            setResult(payload.result);
            onResult?.(Boolean(payload.topic_completed), payload.result.completed);
            setScreen('done');
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not save your adventure. Your matches are still here.');
        } finally {
            lock.current = false;
            setBusy(null);
        }
    };

    const replay = () => {
        if (busy) return;
        setAnswers({}); setMatched({}); setTurned([]); setResult(null); setError(null);
        setStreak(0); setBestStreak(0); setTurns(0); setPoints(0); setPage(0); setRetryTurn(false);
        setRun((value) => value + 1); setScreen('map');
    };

    const openBoards = boards.filter((item) => item.round_indexes.every((index) => answers[String(index)] !== undefined)).length;
    const card = activity.flashcards?.[cardIndex];

    return <section className="quest-shell" aria-label="Starlight trail practice game">
        <header className="quest-topbar">
            <span className="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-widest"><Compass size={19} weight="duotone" /> Xplora adventures</span>
            <div className="flex flex-wrap items-center gap-3 text-xs font-semibold" aria-label="Adventure rewards">
                <span className="inline-flex items-center gap-1.5"><Star size={18} weight="fill" className="text-yellow-300" /> {stars}/{activity.rounds.length} stars</span>
                <span className="inline-flex items-center gap-1.5"><Lightning size={18} weight="fill" className="text-yellow-300" /> {points} run points</span>
            </div>
        </header>

        {screen === 'map' && <div className="quest-map">
            <div className="relative z-10 mx-auto max-w-xl text-center">
                <span className="quest-pill"><Leaf size={16} weight="fill" /> A little thinking. A big adventure.</span>
                <h3 ref={title} tabIndex={-1} className="quest-title mt-4">Bring back<br /><span className="text-primary-dark">the starlight.</span></h3>
                <p className="mx-auto mt-4 max-w-md text-sm leading-relaxed text-muted">The forest has lost its sparkle. Explore the trail, uncover hidden pairs, and collect a star with every connection.</p>
                <p className="mt-2 text-xs font-semibold text-primary-dark">{activity.title}</p>
            </div>
            <div className="quest-islands" aria-label="Adventure map">
                {boards.map((item, index) => {
                    const cleared = item.round_indexes.every((round) => answers[String(round)] !== undefined);
                    const available = index <= openBoards;
                    return <button key={index} type="button" disabled={!available} onClick={() => enter(index)}
                        className={cn('quest-island', cleared && 'is-cleared', !available && 'is-locked')}
                        aria-label={(cleared ? 'Revisit ' : available ? 'Explore ' : 'Locked: ') + (places[index] ?? 'Trail ' + (index + 1))}>
                        <span className="quest-island-crown" aria-hidden="true">{cleared ? <Flag size={34} weight="fill" /> : available ? <Sparkle size={34} weight="duotone" /> : <Lock size={30} weight="duotone" />}</span>
                        <span className="quest-island-land"><span className="quest-tree" /><span className="quest-tree quest-tree-small" /><span className="quest-island-number">{index + 1}</span></span>
                        <span className="mt-5 block text-sm font-bold">{places[index] ?? 'Trail ' + (index + 1)}</span>
                        <span className="mt-1 flex justify-center gap-1" aria-label={item.round_indexes.filter((round) => answers[String(round)] !== undefined).length + ' stars collected'}>
                            {item.round_indexes.map((round) => <Star key={round} size={16} weight={answers[String(round)] !== undefined ? 'fill' : 'regular'} className="text-amber-600" />)}
                        </span>
                    </button>;
                })}
            </div>
            <div className="relative z-10 flex flex-wrap justify-center gap-3">
                <Button onClick={() => enter(Math.min(openBoards, boards.length - 1))}><Compass size={20} />{stars ? 'Continue adventure' : 'Start adventure'}<ArrowRight size={17} /></Button>
                {!!activity.flashcards?.length && <Button variant="secondary" onClick={() => { setScreen('deck'); setShowCard(false); }}>Explore discovery cards</Button>}
            </div>
            <p className="relative z-10 mt-5 text-center text-xs text-muted">No countdown. No lost lives. Just explore at your own pace.</p>
            {(initiallyCompleted || initialBestScore > 0) && <p className="relative z-10 mt-2 text-center text-xs font-semibold text-primary-dark">{initiallyCompleted ? 'You have completed this trail before. Come back for a new run!' : 'Your previous best is saved. Explore again to improve it.'}</p>}
        </div>}

        {screen === 'board' && <>
            <div className="quest-board-heading">
                <button type="button" disabled={!!busy} className="quest-back" onClick={() => setScreen('map')}><ArrowLeft size={16} /> Trail map</button>
                <div className="mt-4 flex flex-wrap items-end justify-between gap-3">
                    <div><p className="text-xs font-bold uppercase tracking-widest text-primary-dark">Expedition {page + 1} of {boards.length}</p>
                        <h3 ref={title} tabIndex={-1} className="mt-1 text-2xl font-bold outline-none">{places[page] ?? 'Starlight trail'}</h3></div>
                    <span className={cn('quest-combo', streak > 1 && 'is-active')}><Fire size={19} weight={streak > 1 ? 'fill' : 'regular'} /> {streak > 1 ? 'Combo ×' + streak : 'Build a combo'}</span>
                </div>
                <div className="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                    <span>Flip a green trail card. Find its golden energy partner.</span>
                    <span>{board?.round_indexes.filter((index) => answers[String(index)] !== undefined).length}/{board?.round_indexes.length} stars restored</span>
                </div>
            </div>
            <div className="quest-board" aria-label="Memory card board" aria-busy={busy === 'move'}>
                {tiles.map((tile, index) => {
                    const revealed = turned.includes(tile.id) || matched[tile.id];
                    return <button key={tile.id} type="button"
                        data-card-id={tile.id} data-card-kind={tile.kind}
                        disabled={!!busy || !!matched[tile.id] || retryTurn || turned.includes(tile.id)}
                        aria-label={(matched[tile.id] ? 'Matched ' : revealed ? '' : 'Turn over ') + tile.kind + ' card ' + (index + 1) + (revealed ? ': ' + tile.text : '')}
                        aria-pressed={!!revealed}
                        onClick={() => void reveal(tile)}
                        className={cn('quest-card', tile.kind === 'energy' && 'is-energy', revealed && 'is-revealed', matched[tile.id] && 'is-matched', retryTurn && turned.includes(tile.id) && 'is-retry')}>
                        <span className="quest-card-inner">
                            <span className="quest-card-face quest-card-back" aria-hidden="true">
                                {tile.kind === 'trail' ? <Leaf size={38} weight="duotone" /> : <Lightning size={38} weight="duotone" />}
                                <span className="mt-3 text-xs font-bold uppercase tracking-widest">{tile.kind === 'trail' ? 'Trail' : 'Energy'}</span>
                                <span className="quest-card-spark"><Sparkle size={15} weight="fill" /></span>
                            </span>
                            <span className="quest-card-face quest-card-front" aria-hidden={!revealed}>
                                <span className="mb-2 text-[10px] font-bold uppercase tracking-widest text-muted">{matched[tile.id] ? 'Star restored' : tile.kind === 'trail' ? 'Discover its partner' : 'Energy tile'}</span>
                                {revealed && <MathText text={tile.text} display="inline" className={cn('font-semibold', tile.kind === 'energy' ? 'text-lg' : 'text-sm')} />}
                                {matched[tile.id] && <Check size={19} weight="bold" className="mt-2 shrink-0 text-primary-dark" />}
                            </span>
                        </span>
                    </button>;
                })}
            </div>
            <div className={cn('quest-feedback', boardComplete && 'is-complete')}>
                <div className="flex items-start gap-3">
                    <span className="quest-guide" aria-hidden="true">{boardComplete ? <Flag size={24} weight="fill" /> : <Sparkle size={24} weight="duotone" />}</span>
                    <div className="min-w-0 flex-1">
                        <p role="status" aria-live="polite" className="text-sm font-semibold">{boardComplete ? 'This part of the forest is glowing again!' : feedback}</p>
                        {boardComplete && <p className="mt-1 text-xs text-muted">You found every pair. Your next discovery is waiting.</p>}
                        {!!explanation && !retryTurn && <details className="mt-2 text-xs text-muted"><summary className="cursor-pointer font-semibold text-primary-dark">Discover the math behind this match</summary><MathText text={explanation} display="inline" className="mt-2 block" /></details>}
                    </div>
                </div>
                {retryTurn && <Button variant="secondary" className="mt-4" onClick={() => { setTurned([]); setRetryTurn(false); setFeedback('Now you know where those cards are. Find a new pair!'); }}>Turn cards back <ArrowsClockwise size={17} /></Button>}
                {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
                {boardComplete && <div className="mt-4 flex flex-wrap items-center gap-3">
                    {page < boards.length - 1
                        ? <Button onClick={() => enter(page + 1)}>Explore the next trail <ArrowRight size={18} /></Button>
                        : <Button loading={busy === 'save'} onClick={() => void finish()}>Claim adventure badge <Trophy size={19} weight="duotone" /></Button>}
                    <span className="text-xs font-semibold text-primary-dark"><Star size={15} weight="fill" className="mr-1 inline text-amber-500" />All stars collected here</span>
                </div>}
            </div>
        </>}

        {screen === 'deck' && card && <div className="p-5 sm:p-8">
            <button type="button" className="quest-back" onClick={() => setScreen('map')}><ArrowLeft size={16} /> Trail map</button>
            <h3 ref={title} tabIndex={-1} className="mt-5 text-2xl font-bold outline-none">The explorer’s field notes</h3>
            <p className="mt-2 text-sm text-muted">A little discovery before your adventure. Tap a card to peek inside.</p>
            <button type="button" aria-pressed={showCard} onClick={() => setShowCard(!showCard)} className="quest-discovery-card mt-5">
                <Sparkle size={30} weight="duotone" className="mb-4 text-primary-dark" />
                <MathText text={showCard ? card.definition : card.term} display="inline" className="text-xl font-semibold" />
                <span className="mt-5 text-xs text-muted">{showCard ? 'Tap to turn back' : card.hint}</span>
            </button>
            <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                <Button variant="secondary" disabled={cardIndex === 0} onClick={() => { setCardIndex(cardIndex - 1); setShowCard(false); }}>Previous</Button>
                <span className="text-xs text-muted">{cardIndex + 1}/{activity.flashcards?.length}</span>
                {cardIndex < (activity.flashcards?.length ?? 0) - 1
                    ? <Button onClick={() => { setCardIndex(cardIndex + 1); setShowCard(false); }}>Next discovery</Button>
                    : <Button onClick={() => enter(Math.min(openBoards, boards.length - 1))}>Start exploring <ArrowRight size={17} /></Button>}
            </div>
        </div>}

        {screen === 'done' && result && <div className="quest-finish">
            <div className="quest-badge" aria-hidden="true"><Trophy size={55} weight="duotone" /><Star size={24} weight="fill" /></div>
            <p className="mt-6 text-xs font-bold uppercase tracking-widest text-primary-dark">Adventure {result.completed ? 'complete' : 'review'}</p>
            <h3 ref={title} tabIndex={-1} className="quest-title mt-2">{result.completed ? 'You brought back the starlight!' : 'There is more to discover.'}</h3>
            <p className="mx-auto mt-4 max-w-md text-sm text-muted">{result.completed ? 'The trail is glowing because of you. Your adventure has been saved.' : 'Some matches changed before your adventure was saved. Play again to reconnect them.'}</p>
            <div className="quest-run-stats">
                <div><Star size={22} weight="fill" /><strong>{result.score}</strong><span>stars restored</span></div>
                <div><Fire size={22} weight="fill" /><strong>{bestStreak}</strong><span>best combo</span></div>
                <div><Compass size={22} weight="duotone" /><strong>{turns}</strong><span>pairs explored</span></div>
            </div>
            <Button className="mx-auto mt-6" onClick={replay}><ArrowsClockwise size={18} /> Begin a new adventure</Button>
        </div>}
    </section>;
}
