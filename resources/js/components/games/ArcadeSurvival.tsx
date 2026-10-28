import { ArrowLeft, ArrowRight, ArrowsClockwise, Check, Crosshair, Fire, Heart, Lightning, Pause, Play, Rocket, ShieldCheck, Skull, Sparkle, Trophy } from '@phosphor-icons/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties, KeyboardEvent } from 'react';
import MathText from '@/components/MathText';
import { postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import type { ActivityGameProps, GameResult } from './ActivityGame';

type Phase = 'briefing' | 'playing' | 'paused' | 'gameover' | 'summary' | 'cards';
type Feedback = { kind: 'hit' | 'miss' | 'timeout'; title: string; explanation: string };

function shuffle<T>(items: T[]): T[] {
    const next = [...items];
    for (let index = next.length - 1; index > 0; index--) {
        const other = Math.floor(Math.random() * (index + 1));
        [next[index], next[other]] = [next[other], next[index]];
    }
    return next;
}

export default function ArcadeSurvival({ activity, submitUrl, checkUrl, initiallyCompleted, initialBestScore = 0, onResult, onMemoryTrail }: ActivityGameProps & { onMemoryTrail: () => void }) {
    const [phase, setPhase] = useState<Phase>('briefing');
    const [mode, setMode] = useState<'arcade' | 'survival'>('arcade');
    const [wave, setWave] = useState(0);
    const [run, setRun] = useState(0);
    const [selected, setSelected] = useState(0);
    const [typedAnswer, setTypedAnswer] = useState('');
    const [health, setHealth] = useState(3);
    const [points, setPoints] = useState(0);
    const [combo, setCombo] = useState(0);
    const [bestCombo, setBestCombo] = useState(0);
    const [answers, setAnswers] = useState<Record<string, string>>({});
    const [remaining, setRemaining] = useState(0);
    const [feedback, setFeedback] = useState<Feedback | null>(null);
    const [busy, setBusy] = useState<'shot' | 'save' | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<GameResult | null>(null);
    const [cardIndex, setCardIndex] = useState(0);
    const [flipped, setFlipped] = useState(false);
    const requestLock = useRef(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const arena = useRef<HTMLDivElement>(null);
    const round = activity.rounds[wave];
    const total = activity.rounds.length;
    const solved = Object.keys(answers).length;
    const duration = Math.min(90, Math.max(35, (round?.prompt.split(/\s+/).length ?? 0) * 1.2 + 20));
    const targets = useMemo(() => {
        if (!round) return [];
        const board = activity.boards?.find((item) => item.round_indexes.includes(round.index));
        const options = [...new Set(round.options.map(String))];
        const boardOptions = [...new Set(board?.tiles ?? [])];
        if (options.length <= 4 && options.length >= 2) return shuffle(options);
        if (options.length < 2 && boardOptions.length < 2) return [];
        const candidates = options.length ? boardOptions.filter((option) => options.includes(option)) : [...boardOptions];
        for (const option of shuffle(options)) {
            if (candidates.length >= 4) break;
            if (!candidates.includes(option)) candidates.push(option);
        }
        return shuffle(candidates);
    }, [activity.boards, round, run]);
    const laneCount = Math.max(1, targets.length);
    const shipPosition = ((selected + 0.5) / laneCount) * 100;
    const shieldDamage = () => {
        setHealth((value) => Math.max(0, value - 1));
        setCombo(0);
        if (health <= 1) setPhase('gameover');
    };

    useEffect(() => { heading.current?.focus({ preventScroll: true }); }, [phase]);
    useEffect(() => {
        if (phase !== 'playing' || mode !== 'survival' || feedback || busy || error) return;
        let previous = performance.now();
        const interval = window.setInterval(() => {
            const now = performance.now();
            const elapsed = Math.max(0, (now - previous) / 1000);
            previous = now;
            setRemaining((value) => Math.max(0, value - elapsed));
        }, 200);
        return () => window.clearInterval(interval);
    }, [phase, mode, feedback, busy, error]);
    useEffect(() => {
        if (phase === 'playing' && mode === 'survival' && remaining <= 0 && !feedback && !busy && !error) {
            setFeedback({ kind: 'timeout', title: 'Impact! One shield lost.', explanation: 'Your solved waves are safe. Take another look at the math, then relaunch this wave.' });
            setHealth((value) => Math.max(0, value - 1));
            if (health <= 1) setPhase('gameover');
            setCombo(0);
        }
    }, [phase, mode, remaining, feedback, busy, error, health]);
    useEffect(() => {
        const autoPause = () => {
            if (document.hidden) setPhase((current) => current === 'playing' ? 'paused' : current);
        };
        document.addEventListener('visibilitychange', autoPause);
        return () => document.removeEventListener('visibilitychange', autoPause);
    }, []);

    const launch = () => {
        setRemaining(duration);
        setPhase('playing');
        window.requestAnimationFrame(() => arena.current?.focus({ preventScroll: true }));
    };
    const restart = () => {
        if (requestLock.current) return;
        setWave(0); setRun((value) => value + 1); setSelected(0); setTypedAnswer('');
        setHealth(3); setPoints(0); setCombo(0); setBestCombo(0); setAnswers({});
        setFeedback(null); setResult(null); setError(null); setPhase('briefing');
    };
    const saveRun = async (validated: Record<string, string>) => {
        if (requestLock.current || Object.keys(validated).length !== total) return;
        requestLock.current = true;
        setBusy('save'); setError(null);
        try {
            const response = await postJson<{ result: GameResult; topic_completed: boolean }>(submitUrl, { answers: validated });
            setResult(response.result);
            onResult?.(Boolean(response.topic_completed), response.result.completed);
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Could not save your mission. Your cleared waves are still here.');
        } finally {
            requestLock.current = false;
            setBusy(null);
        }
    };
    const fire = async () => {
        const answer = targets.length ? targets[selected] : typedAnswer.trim();
        if (!round || !answer || requestLock.current || phase !== 'playing' || feedback) return;
        requestLock.current = true;
        setBusy('shot'); setError(null);
        let completedAnswers: Record<string, string> | null = null;
        try {
            const response = await postJson<{ correct: boolean; explanation: string | null }>(checkUrl!, { round: round.index, answer, revision: activity.revision });
            if (response.correct === true) {
                const next = { ...answers, [String(round.index)]: answer };
                const nextCombo = combo + 1;
                setAnswers(next); setCombo(nextCombo); setBestCombo((value) => Math.max(value, nextCombo));
                setPoints((value) => value + 100 + Math.min(nextCombo - 1, 4) * 25);
                setFeedback({ kind: 'hit', title: nextCombo > 1 ? `Direct hit! Combo ×${nextCombo}` : 'Direct hit! Wave cleared.', explanation: response.explanation ?? 'Your answer was checked. Get ready for the next wave.' });
                if (Object.keys(next).length % 3 === 0) setHealth((value) => Math.min(3, value + 1));
                if (Object.keys(next).length === total) { completedAnswers = next; setPhase('summary'); }
            } else {
                setFeedback({ kind: 'miss', title: 'Miss! One shield lost.', explanation: 'Recheck the example from your lesson and choose another target. Your cleared waves stay safe.' });
                shieldDamage();
            }
        } catch (requestError) {
            setError(requestError instanceof Error ? requestError.message : 'Connection interrupted. Your shields and progress are safe.');
        } finally {
            requestLock.current = false;
            setBusy(null);
        }
        if (completedAnswers) await saveRun(completedAnswers);
    };
    const nextWave = () => {
        if (feedback?.kind === 'hit') {
            const nextRound = activity.rounds[wave + 1];
            setWave((value) => value + 1); setSelected(0); setTypedAnswer('');
            setRemaining(Math.min(90, Math.max(35, (nextRound?.prompt.split(/\s+/).length ?? 0) * 1.2 + 20)));
        } else if (feedback?.kind === 'timeout') {
            setRemaining(duration);
        }
        setFeedback(null); setError(null);
        arena.current?.focus({ preventScroll: true });
    };
    const controls = (event: KeyboardEvent<HTMLDivElement>) => {
        if (event.target instanceof HTMLInputElement || phase !== 'playing' || feedback || busy) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            setSelected((value) => (value + (event.key === 'ArrowRight' ? 1 : laneCount - 1)) % laneCount);
        } else if (/^[1-4]$/.test(event.key) && Number(event.key) <= targets.length) {
            event.preventDefault(); setSelected(Number(event.key) - 1);
        } else if (event.code === 'Space') {
            event.preventDefault(); void fire();
        } else if (event.key.toLowerCase() === 'p' || event.key === 'Escape') {
            event.preventDefault(); setPhase('paused');
        }
    };
    const discoveryCard = activity.flashcards?.[cardIndex];

    return <section className={cn('arcade-shell', phase === 'paused' && 'is-paused')} aria-label="Math arcade">
        <header className="arcade-hud">
            <div className="flex min-w-0 items-center gap-3"><span className="arcade-emblem"><Rocket size={23} weight="duotone" /></span><div className="min-w-0"><p className="arcade-eyebrow">Xplora arcade</p><p className="mt-1 text-sm font-semibold text-white [overflow-wrap:anywhere]">{activity.title}</p></div></div>
            <div className="flex flex-wrap items-center gap-3 text-xs font-bold">
                <span className="arcade-shields" aria-label={`${health} shields remaining`}>{[1, 2, 3].map((heart) => <Heart key={heart} size={20} weight={heart <= health ? 'fill' : 'regular'} className={heart <= health ? 'text-primary-light' : 'text-emerald-800'} />)}</span>
                <span className="arcade-score"><Lightning size={16} weight="fill" /> {points.toLocaleString()} XP</span>
            </div>
        </header>

        {phase === 'briefing' && <div className="arcade-briefing">
            <div className="arcade-orbit" aria-hidden="true"><span /><Ship /></div>
            <div className="relative z-10 max-w-xl"><p className="arcade-eyebrow">Your math. A whole new mission.</p><h3 ref={heading} tabIndex={-1} className="arcade-title">Think fast.<br /><span>Defend the stars.</span></h3>
                <p className="mt-4 max-w-lg text-sm leading-7 text-emerald-100/90">Pilot your ship, target the right answer, and blast through {total} waves from this topic. Stack combos. Protect your shields. Reach the final sector.</p>
                <div className="arcade-mode-grid" aria-label="Choose game mode">
                    <button type="button" aria-pressed={mode === 'arcade'} className={cn('arcade-mode', mode === 'arcade' && 'is-selected')} onClick={() => setMode('arcade')}><Rocket size={23} /><strong>Arcade</strong><span>Three shields. No countdown. Aim at your own pace.</span></button>
                    <button type="button" aria-pressed={mode === 'survival'} className={cn('arcade-mode', mode === 'survival' && 'is-selected')} onClick={() => setMode('survival')}><Fire size={23} /><strong>Survival</strong><span>Incoming targets. Beat the clock and keep your ship alive.</span></button>
                </div>
                <button type="button" className="arcade-primary" onClick={launch} disabled={!total}><Play size={19} weight="fill" /> Launch {mode === 'arcade' ? 'arcade' : 'survival'} <ArrowRight size={18} /></button>
                <p className="mt-4 text-xs leading-6 text-emerald-100/75">Tap a target, then fire. Keyboard: ← → or 1–4 to aim, Space to fire, P to pause. Every 3 cleared waves recharge a shield.</p>
                {(initiallyCompleted || initialBestScore > 0) && <p className="mt-2 text-xs font-semibold text-primary-light">{initiallyCompleted ? 'Topic practice already completed. Play again for a new high combo.' : `Saved best: ${initialBestScore}%. Build a fresh run.`}</p>}
                <div className="mt-5 flex flex-wrap gap-x-5 gap-y-3">{!!activity.flashcards?.length && <button type="button" className="arcade-text-button" onClick={() => { setPhase('cards'); setFlipped(false); }}>Review topic cards</button>}<button type="button" className="arcade-text-button" onClick={onMemoryTrail}>Play Memory Trail</button></div>
            </div>
        </div>}

        {(phase === 'playing' || phase === 'paused' || phase === 'gameover') && round && <>
            <div className="arcade-wavebar"><span>Sector {Math.floor(wave / 3) + 1} <span className="text-emerald-300/70">/</span> Wave {wave + 1} of {total}</span><span className={cn('arcade-combo', combo > 1 && 'is-hot')}><Fire size={16} weight="fill" /> {combo > 1 ? `Combo ×${combo}` : 'Build a combo'}</span><button type="button" onClick={() => setPhase('paused')} disabled={!!busy || phase !== 'playing'} className="arcade-icon-button" aria-label="Pause mission"><Pause size={17} /> Pause</button></div>
            <div className="arcade-progress" role="progressbar" aria-label="Waves cleared" aria-valuemin={0} aria-valuemax={total} aria-valuenow={solved}><span style={{ width: `${(solved / Math.max(1, total)) * 100}%` }} /></div>
            {phase === 'paused' ? <div className="arcade-intermission"><Pause size={46} /><h3 ref={heading} tabIndex={-1}>Mission paused</h3><p>Your ship and countdown are on hold. Take a breath or review the topic.</p><button type="button" className="arcade-primary" onClick={() => setPhase('playing')}><Play size={18} /> Resume mission</button></div>
            : phase === 'gameover' ? <div className="arcade-intermission"><Skull size={50} className="text-amber-200" /><h3 ref={heading} tabIndex={-1}>Shields down. Come back stronger.</h3><p>{solved} cleared waves are safe. Repair your ship and try the current math challenge again.</p><button type="button" className="arcade-primary" onClick={() => { setHealth(3); setFeedback(null); setError(null); setRemaining(duration); setPhase('playing'); }}>Repair and continue <ShieldCheck size={19} /></button><button type="button" className="arcade-text-button" onClick={restart}>Start a fresh run</button></div>
            : <div ref={arena} tabIndex={0} onKeyDown={controls} className="arcade-playfield" aria-label="Mission controls">
                <div className="arcade-challenge"><p className="arcade-eyebrow"><Crosshair size={15} /> Target briefing</p><div className="mt-3 text-lg font-semibold leading-8 text-white"><MathText text={round.prompt} display="inline" /></div></div>
                <div className="arcade-arena" data-busy={busy === 'shot' ? 'true' : 'false'} style={{ '--ship-x': `${shipPosition}%`, '--approach': mode === 'survival' ? `${(1 - remaining / duration) * 48}px` : '0px' } as CSSProperties}>
                    <div className="arcade-targets" style={{ gridTemplateColumns: `repeat(${laneCount}, minmax(0, 1fr))` }} role="group" aria-label="Answer targets">
                        {targets.map((target, index) => <button key={target} type="button" data-target-answer={target} aria-pressed={selected === index} disabled={!!busy || !!feedback} onClick={() => setSelected(index)} className={cn('arcade-target', selected === index && 'is-aimed', feedback?.kind === 'hit' && selected === index && 'is-destroyed')}><span className="arcade-target-number">0{index + 1}</span><span className="arcade-drone" aria-hidden="true"><span /><span /><span /></span><MathText text={target} display="inline" /><span className="arcade-target-lock" aria-hidden="true">{selected === index ? <Crosshair size={17} /> : '◇'}</span></button>)}
                        {!targets.length && <label className="arcade-free-answer">Set your transmission<input aria-label="Your math answer" autoComplete="off" value={typedAnswer} onChange={(event) => setTypedAnswer(event.target.value)} disabled={!!busy || !!feedback} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); void fire(); } }} /></label>}
                    </div>
                    <div className="arcade-laser" aria-hidden="true" />
                    <div className="arcade-player" aria-hidden="true"><Ship /><span /></div>
                    <div className="arcade-defense-line" aria-hidden="true" />
                    <span className="arcade-station-label">DEFENSE GRID · {mode === 'survival' ? 'SURVIVAL' : 'ARCADE'}</span>
                </div>
                {mode === 'survival' && <div className="arcade-countdown"><div><span>Incoming wave</span><span aria-label="Seconds until impact">{Math.ceil(remaining)}s</span></div><div role="progressbar" aria-label="Time before impact" aria-valuemin={0} aria-valuemax={duration} aria-valuenow={Math.round(remaining)}><span style={{ width: `${Math.max(0, remaining / duration) * 100}%` }} /></div></div>}
                <div className="arcade-fire-controls"><button type="button" className="arcade-icon-button" aria-label="Aim left" onClick={() => setSelected((value) => (value + laneCount - 1) % laneCount)} disabled={!!busy || !!feedback}><ArrowLeft size={20} /></button><button type="button" className="arcade-primary arcade-fire" disabled={!!busy || !!feedback || (!targets.length && !typedAnswer.trim())} onClick={() => { void fire(); }}><Crosshair size={20} /> {busy === 'shot' ? 'Checking shot…' : 'Fire at target'} <span aria-hidden="true">↵</span></button><button type="button" className="arcade-icon-button" aria-label="Aim right" onClick={() => setSelected((value) => (value + 1) % laneCount)} disabled={!!busy || !!feedback}><ArrowRight size={20} /></button></div>
                <div className="arcade-message" aria-live="polite">
                    {feedback ? <><p className={cn('font-bold', feedback.kind === 'hit' ? 'text-primary-light' : 'text-amber-200')}>{feedback.title}</p><div className="mt-2 text-sm leading-6 text-emerald-100/90"><MathText text={feedback.explanation} display="inline" /></div><button type="button" className="arcade-text-button mt-3" onClick={nextWave}>{feedback.kind === 'hit' ? 'Next wave' : 'Try this wave again'} <ArrowRight size={15} /></button></> : <p className="text-xs text-emerald-100/75">Aim at the correct answer. Fire to clear the wave. {mode === 'arcade' ? 'No timer. Make your move when ready.' : 'Pause whenever you need a moment.'}</p>}
                </div>
                {error && <div role="alert" className="arcade-error">{error} <span>Your shields and cleared waves are safe. Fire again to retry.</span></div>}
            </div>}
        </>}

        {phase === 'summary' && <div className="arcade-intermission arcade-summary"><span className="arcade-trophy"><Trophy size={50} weight="duotone" /></span><p className="arcade-eyebrow">All sectors defended</p><h3 ref={heading} tabIndex={-1}>Mission accomplished.</h3><p>You cleared all {total} math waves in {mode} mode.</p><div className="arcade-stats"><div><strong>{points}</strong><span>Arcade XP</span></div><div><strong>×{bestCombo}</strong><span>Best combo</span></div><div><strong>{solved}/{total}</strong><span>Waves cleared</span></div></div>
            {busy === 'save' ? <p role="status">Saving your topic practice…</p> : result ? <p className="arcade-saved"><Check size={19} /> {result.completed ? 'Topic practice complete' : 'Practice saved'} · {result.percentage}%</p> : <button type="button" className="arcade-primary" onClick={() => { void saveRun(answers); }}>Retry saving mission</button>}
            {error && <p role="alert" className="arcade-error">{error} Your cleared waves are still here.</p>}
            <p className="text-xs text-emerald-100/75">Arcade XP is for this run. Topic scores are checked and saved separately.</p>
            <button type="button" disabled={!!busy || !result} className="arcade-primary" onClick={restart}><ArrowsClockwise size={18} /> Play another mission</button>
        </div>}

        {phase === 'cards' && discoveryCard && <div className="arcade-intermission"><p className="arcade-eyebrow">Flight manual · {cardIndex + 1}/{activity.flashcards!.length}</p><h3 ref={heading} tabIndex={-1}>Know your topic.</h3><button type="button" className="arcade-flashcard" aria-label="Flip topic card" aria-pressed={flipped} onClick={() => setFlipped((value) => !value)}><Sparkle size={25} /><MathText text={flipped ? discoveryCard.definition : discoveryCard.term} display="inline" /><span>{flipped ? 'Tap to see the question' : 'Tap to reveal the explanation'}</span></button><div className="flex flex-wrap justify-center gap-3"><button type="button" className="arcade-icon-button" disabled={cardIndex === 0} onClick={() => { setCardIndex((value) => value - 1); setFlipped(false); }}><ArrowLeft size={17} /> Previous card</button><button type="button" className="arcade-icon-button" disabled={cardIndex === activity.flashcards!.length - 1} onClick={() => { setCardIndex((value) => value + 1); setFlipped(false); }}>Next card <ArrowRight size={17} /></button></div><button type="button" className="arcade-text-button" onClick={() => setPhase('briefing')}>Back to mission</button></div>}
    </section>;
}

function Ship() {
    return <svg viewBox="0 0 100 110" fill="none" aria-hidden="true"><path d="M50 5 69 52 93 78 62 72 50 88 38 72 7 78 31 52Z" fill="#ddf7e8" stroke="#78d99d" strokeWidth="2" /><path d="m50 16 11 39-11 17-11-17Z" fill="#143c29" /><path d="m50 24 6 29-6 11-6-11Z" fill="#2fbf71" /><path d="m20 69 15-13-4 17Zm60 0L65 56l4 17Z" fill="#73b889" /><path d="m42 83 8 24 8-24" fill="#f4c542" /><path d="m47 84 3 15 3-15" fill="#fff3a5" /></svg>;
}
