import useContentGeneration from '@/lib/useContentGeneration';
import { CaretLeft, CaretRight, Check, Circle, Trophy } from '@phosphor-icons/react';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import MathText from '@/components/MathText';
import LessonContent from '@/components/LessonContent';
import GenerationStatus from '@/components/GenerationStatus';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import { EmptyState } from '@/components/ui/States';
import ActivityGame from '@/components/games/ActivityGame';
import TopicNotebook from '@/components/notes/TopicNotebook';
import StudentLayout from '@/layouts/StudentLayout';
import { cn, formatDuration } from '@/lib/utils';
import type { GameRound, SharedProps, TopicProgressState } from '@/types';

type Stage = 'intro' | 'lesson' | 'video' | 'practice' | 'notes' | 'done';

interface TopicProps {
    term: { name: string; slug: string };
    topic: {
        id: number;
        title: string;
        slug: string;
        short_description: string | null;
        learning_objective: string | null;
        estimated_minutes: number;
        position: number;
        total: number;
    };
    lesson: {
        id: number;
        title: string;
        introduction: string | null;
        sections: { id: number; title: string | null; body: string }[];
        videos: {
            id: number;
            title: string;
            embed_url: string;
            watch_url: string;
            thumbnail_url: string | null;
            author: string | null;
            source: string;
            duration_seconds: number;
        }[];
    } | null;
    evaluation: {
        id: number;
        title: string;
        instructions: string | null;
        passing_score: number;
        question_count: number;
    } | null;
    activity: {
        id: number;
        type: string;
        title: string;
        instructions: string | null;
        rounds: GameRound[];
        flashcards?: { card_id: number; term: string; definition: string; hint: string }[];
        passing_percentage: number;
    } | null;
    progress: TopicProgressState;
    note: { drawing: string | null; updated_at: string | null; save_url: string };
    navigation: {
        previous: { title: string; slug: string } | null;
        next: { title: string; slug: string } | null;
    };
}

const stageOrder: Stage[] = ['intro', 'lesson', 'video', 'practice', 'notes', 'done'];

export default function Topic({ term, topic, lesson, evaluation, activity, progress, note, navigation }: TopicProps) {
    const baseUrl = `/learn/${term.slug}/${topic.slug}`;
    const hasVideo = (lesson?.videos.length ?? 0) > 0;
    // Administrators read the material but never sit the evaluation or the game.
    const canTake = usePage<SharedProps>().props.auth.user?.can_take_quizzes ?? true;
    const afterLesson: Stage = canTake ? 'practice' : 'notes';

    const initialStage: Stage = !progress.started
        ? 'intro'
        : progress.lesson_viewed
          ? afterLesson
          : 'lesson';

    const [stage, setStage] = useState<Stage>(initialStage);
    const [localProgress, setLocalProgress] = useState<TopicProgressState>(progress);
    const [gameCompleted, setGameCompleted] = useState(progress.activity_completed);
    const [generationKind, setGenerationKind] = useState<'activity' | 'evaluation' | null>(null);
    const generationKindRef = useRef(generationKind);
    generationKindRef.current = generationKind;
    const generation = useContentGeneration(`student:${usePage<SharedProps>().props.auth.user?.id}:${topic.id}`, () => {
        if (generationKindRef.current === 'evaluation') router.visit(`${baseUrl}/evaluation`);
        else router.reload({ only: ['activity', 'evaluation', 'progress'] });
    });
    const generating = generation.busy ? (generationKind ?? 'activity') : null;
    const prepare = (kind: 'activity' | 'evaluation') => {
        setGenerationKind(kind);
        void generation.run(`/generation/topics/${topic.id}/${kind}`);
    };

    const sections = lesson?.sections ?? [];

    /* ------------------------------------------------------------------
     | Guided reading
     |
     | "I've read this" in one click is not reading. A student who has not
     | finished the lesson steps through it one section at a time, and each
     | section unlocks the next only after a minimum dwell time AND its end
     | has actually been scrolled into view. Staff previews and re-reads
     | (guided = false) move through the steps freely.
     * ------------------------------------------------------------------*/
    const guided = canTake && !localProgress.lesson_viewed && sections.length > 0;

    const [step, setStep] = useState(0);
    const [dwell, setDwell] = useState(0);
    const [dwellStep, setDwellStep] = useState(0);
    const [reachedEnd, setReachedEnd] = useState(false);
    const [readSteps, setReadSteps] = useState<number[]>([]);
    const [savingLesson, setSavingLesson] = useState(false);
    const cardRef = useRef<HTMLDivElement>(null);
    const sectionRef = useRef<HTMLDivElement>(null);

    const sectionWords = (sections[step]?.body ?? '').trim().split(/\s+/).filter(Boolean).length;
    // ~150ms per word, clamped to 4–15s: enough to force a real pass over
    // the text without ever feeling like a timer penalty.
    const requiredMs = Math.min(15000, Math.max(4000, sectionWords * 150));
    const stepReady = !guided || readSteps.includes(step) || (dwell >= requiredMs && reachedEnd);
    const timeLeft = Math.max(0, Math.ceil((requiredMs - dwell) / 1000));

    // Reset the dwell clock during render when the step changes — doing it
    // in an effect would let the previous section's elapsed time leak into
    // the auto-complete check for a frame, instantly marking the new
    // section as read.
    if (dwellStep !== step) {
        setDwellStep(step);
        setDwell(0);
    }

    // Dwell timer for the section currently on screen.
    useEffect(() => {
        if (stage !== 'lesson' || !guided || readSteps.includes(step)) {
            return undefined;
        }

        const start = Date.now();
        const timer = window.setInterval(() => setDwell(Date.now() - start), 200);

        return () => window.clearInterval(timer);
    }, [stage, guided, step, readSteps]);

    // "Reached the end": the section's bottom edge is on screen. Content
    // that fits the viewport satisfies this immediately.
    useEffect(() => {
        if (stage !== 'lesson') {
            return undefined;
        }

        const check = () => {
            const element = sectionRef.current;
            setReachedEnd(
                !element || element.getBoundingClientRect().bottom <= window.innerHeight + 64,
            );
        };
        check();
        window.addEventListener('scroll', check, { passive: true });
        window.addEventListener('resize', check);

        return () => {
            window.removeEventListener('scroll', check);
            window.removeEventListener('resize', check);
        };
    }, [stage, step]);

    // Both conditions met → the section counts as read and unlocks the next.
    useEffect(() => {
        if (guided && dwell >= requiredMs && reachedEnd && !readSteps.includes(step)) {
            setReadSteps((current) => [...current, step]);
        }
    }, [guided, dwell, requiredMs, reachedEnd, step, readSteps]);

    const startTopic = () => {
        // "Topic started" is a real learning event — recorded when the
        // student actually begins, not merely on page load.
        router.post(
            `${baseUrl}/start`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setLocalProgress((current) => ({ ...current, started: true }));
                    setStage('lesson');
                },
                onError: () => undefined,
            },
        );
    };

    const markLessonViewed = () => {
        setSavingLesson(true);
        router.post(
            `${baseUrl}/lesson-viewed`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setLocalProgress((current) => ({
                        ...current,
                        started: true,
                        lesson_viewed: true,
                    }));
                    setStage(hasVideo ? 'video' : afterLesson);
                },
                onError: () => undefined,
                onFinish: () => setSavingLesson(false),
            },
        );
    };

    const goToStep = (target: number) => {
        const bounded = Math.max(0, Math.min(sections.length - 1, target));
        if (bounded === step) return;
        // Forward movement requires the current section to be read.
        if (bounded > step && !stepReady) return;
        setStep(bounded);

        // New section renders above the buttons — bring its start back into
        // view so the reader is not staring at stale content.
        const card = cardRef.current;
        if (card && card.getBoundingClientRect().top < 0) {
            card.scrollIntoView({ block: 'start' });
        }
    };

    // Practice/video stay locked until the lesson has been read, so the
    // stage chips cannot be used to skip straight to the tasks.
    const stagesLocked = guided;
    const chipOpen = (item: Stage) =>
        !stagesLocked || item === 'intro' || item === 'lesson' || item === 'notes';

    const visibleStages = stageOrder.filter((item) => {
        if (item === 'video') return hasVideo;
        if (item === 'done') return false;
        if (item === 'practice') return canTake;
        return true;
    });

    const stageIndex = Math.max(0, visibleStages.indexOf(stage));
    const completionSteps = [
        { label: 'Lesson read', done: localProgress.lesson_viewed },
        ...(canTake ? [{ label: 'Evaluation done', done: localProgress.evaluation_completed }] : []),
        ...(activity && canTake ? [{ label: 'Mini-game done', done: gameCompleted }] : []),
    ];
    const completionPercent =
        completionSteps.length > 0
            ? (completionSteps.filter((step) => step.done).length / completionSteps.length) * 100
            : 100;

    return (
        <StudentLayout>
            <nav aria-label="Breadcrumb" className="mb-3 text-sm text-muted">
                <Link href="/learn" className="hover:text-primary-dark">
                    Learn
                </Link>{' '}
                /{' '}
                <Link href={`/learn/${term.slug}`} className="hover:text-primary-dark">
                    {term.name}
                </Link>{' '}
                / <span className="font-semibold text-ink">{topic.title}</span>
            </nav>

            <div className="mb-6">
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">{topic.title}</h1>
                    {localProgress.completed && (
                        <Badge tone="green">
                            <Check size={14} aria-hidden="true" /> Completed
                        </Badge>
                    )}
                </div>
                <p className="mt-1 text-sm text-muted">
                    Topic {topic.position} of {topic.total} · ~{topic.estimated_minutes} minutes
                </p>

                <div className="mt-4 flex flex-wrap gap-2" aria-label="Topic stages">
                    {visibleStages.map((item, index) => {
                        const open = chipOpen(item);

                        return (
                            <button
                                key={item}
                                type="button"
                                disabled={!open}
                                onClick={() => open && setStage(item)}
                                aria-current={stage === item ? 'step' : undefined}
                                title={open ? undefined : 'Finish reading the lesson first'}
                                className={cn(
                                    'rounded-xl px-4 py-2 text-xs font-semibold capitalize transition',
                                    !open && 'cursor-not-allowed border border-line bg-white text-muted/50',
                                    open &&
                                        (stage === item
                                            ? 'bg-primary-dark text-white'
                                            : index < stageIndex
                                              ? 'bg-primary-light text-primary-dark'
                                              : 'border border-line bg-white text-muted'),
                                )}
                            >
                                {item === 'done' ? 'complete' : item}
                            </button>
                        );
                    })}
                </div>
                {stagesLocked && (
                    <p className="mt-2 text-xs font-semibold text-muted">
                        Practice unlocks once you have read the lesson.
                    </p>
                )}
            </div>

            <div className="space-y-5">
                {stage === 'intro' && (
                    <Card className="page-enter">
                        <p className="text-xs font-bold uppercase tracking-wide text-primary-dark">What you will learn</p>
                        <p className="mt-2 text-lg font-semibold text-ink">
                            {topic.learning_objective || topic.short_description || 'Open this topic to get started.'}
                        </p>
                        <dl className="mt-4 flex flex-wrap gap-4 text-sm text-muted">
                            <div>
                                <dt className="font-semibold text-ink">Estimated time</dt>
                                <dd>{topic.estimated_minutes} minutes</dd>
                            </div>
                            {evaluation && (
                                <div>
                                    <dt className="font-semibold text-ink">Evaluation</dt>
                                    <dd>
                                        {evaluation.question_count} questions · pass at {evaluation.passing_score}%
                                    </dd>
                                </div>
                            )}
                            {activity && (
                                <div>
                                    <dt className="font-semibold text-ink">Practice game</dt>
                                    <dd>{activity.rounds.length} rounds</dd>
                                </div>
                            )}
                        </dl>
                        <div className="mt-6">
                            <Button onClick={startTopic}>Start topic</Button>
                        </div>
                    </Card>
                )}

                {stage === 'lesson' && (
                    <div className="space-y-5 page-enter">
                        {lesson && sections.length > 0 ? (
                            <div ref={cardRef}>
                                <Card>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <CardTitle>{lesson.title}</CardTitle>
                                            {lesson.introduction && (
                                                <p className="mt-1 text-sm text-muted">
                                                    <MathText text={lesson.introduction} display="inline" />
                                                </p>
                                            )}
                                        </div>
                                        <span className="shrink-0 rounded-full bg-primary-light px-3 py-1 text-xs font-bold text-primary-dark">
                                            Section {step + 1} of {sections.length}
                                        </span>
                                    </div>

                                    {/* Reading progress — how many sections are actually read */}
                                    <div className="mt-4">
                                        <ProgressBar
                                            value={
                                                sections.length > 0
                                                    ? (readSteps.filter((index) => index < sections.length).length /
                                                          sections.length) *
                                                          100
                                                    : 100
                                            }
                                            label="Lesson progress"
                                            showValue={false}
                                        />
                                        <ol className="mt-2 flex flex-wrap gap-1.5" aria-label="Sections">
                                            {sections.map((section, index) => {
                                                const read = readSteps.includes(index);

                                                return (
                                                    <li key={section.id}>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                index <= step || read || !guided
                                                                    ? goToStep(index)
                                                                    : undefined
                                                            }
                                                            disabled={index > step && !read && guided}
                                                            aria-label={`Section ${index + 1}${
                                                                read ? ' (read)' : ''
                                                            }`}
                                                            aria-current={index === step ? 'step' : undefined}
                                                            className={cn(
                                                                'flex h-7 min-w-7 items-center justify-center rounded-full px-2 text-[11px] font-bold transition',
                                                                index === step
                                                                    ? 'bg-primary-dark text-white'
                                                                    : read
                                                                      ? 'bg-primary-light text-primary-dark'
                                                                      : 'cursor-not-allowed border border-line bg-white text-muted/60',
                                                            )}
                                                        >
                                                            {read && index !== step ? (
                                                                <Check size={12} weight="duotone" aria-hidden="true" />
                                                            ) : (
                                                                index + 1
                                                            )}
                                                        </button>
                                                    </li>
                                                );
                                            })}
                                        </ol>
                                    </div>

                                    {/* Current section only — one thing to read at a time */}
                                    <section
                                        key={step}
                                        ref={sectionRef}
                                        className="page-enter mt-5 rounded-2xl bg-canvas p-4 sm:p-5"
                                    >
                                        <p className="text-xs font-bold uppercase tracking-wide text-primary-dark">
                                            Step {step + 1}
                                        </p>
                                        {sections[step]?.title && (
                                            <h3 className="mt-1 font-bold text-ink">{sections[step].title}</h3>
                                        )}
                                        <div className="mt-5"><LessonContent text={sections[step]?.body ?? ''} /></div>
                                    </section>

                                    {/* Reading meter — only in guided mode, and only while the
                                        section has not been read yet. */}
                                    {guided && !readSteps.includes(step) && (
                                        <div
                                            aria-live="polite"
                                            className="mt-4 rounded-2xl border border-line bg-white px-4 py-3"
                                        >
                                            {stepReady ? (
                                                <p className="flex items-center gap-2 text-sm font-semibold text-primary-dark">
                                                    <Check size={16} weight="duotone" aria-hidden="true" />
                                                    Section read — continue when you are ready.
                                                </p>
                                            ) : (
                                                <>
                                                    <div className="flex items-center justify-between gap-3 text-sm">
                                                        <span className="font-semibold text-ink">
                                                            {reachedEnd
                                                                ? 'Reading…'
                                                                : 'Scroll to the end of this section'}
                                                        </span>
                                                        <span className="shrink-0 font-semibold text-muted">
                                                            {timeLeft}s
                                                        </span>
                                                    </div>
                                                    <div className="mt-2">
                                                        <ProgressBar
                                                            value={
                                                                reachedEnd
                                                                    ? Math.min(
                                                                          100,
                                                                          (dwell / requiredMs) * 100,
                                                                      )
                                                                    : 0
                                                            }
                                                            showValue={false}
                                                            label="Section read time"
                                                        />
                                                    </div>
                                                    <p className="mt-2 text-xs text-muted">
                                                        {reachedEnd
                                                            ? 'Take your time — the next section unlocks in a moment.'
                                                            : 'Read through, then scroll down to the end of the section.'}
                                                    </p>
                                                </>
                                            )}
                                        </div>
                                    )}

                                    <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
                                        <Button
                                            variant="secondary"
                                            onClick={() => goToStep(step - 1)}
                                            disabled={step === 0}
                                        >
                                            <CaretLeft size={16} aria-hidden="true" /> Back
                                        </Button>

                                        {step < sections.length - 1 ? (
                                            <Button onClick={() => goToStep(step + 1)} disabled={!stepReady}>
                                                Next section <CaretRight size={16} aria-hidden="true" />
                                            </Button>
                                        ) : (
                                            <Button
                                                onClick={markLessonViewed}
                                                disabled={!stepReady}
                                                loading={savingLesson}
                                            >
                                                {localProgress.lesson_viewed ? (
                                                    'Continue'
                                                ) : (
                                                    <>
                                                        I've read this
                                                        <Check size={16} aria-hidden="true" />
                                                    </>
                                                )}
                                            </Button>
                                        )}
                                    </div>
                                </Card>
                            </div>
                        ) : lesson ? (
                            <Card>
                                <CardTitle>{lesson.title}</CardTitle>
                                <div className="mt-4">
                                    <EmptyState
                                        title="Lesson content coming soon"
                                        description="Your teacher has not published any sections for this topic yet."
                                    />
                                </div>
                                <div className="mt-6">
                                    <Button onClick={markLessonViewed} loading={savingLesson}>
                                        {localProgress.lesson_viewed ? 'Continue' : "I've read this"}
                                    </Button>
                                </div>
                            </Card>
                        ) : (
                            <Card>
                                <EmptyState
                                    title="No lesson published yet"
                                    description="This topic does not have a lesson body right now — continue when you are ready."
                                    action={
                                        <Button variant="secondary" onClick={() => setStage('practice')}>
                                            Go to practice
                                        </Button>
                                    }
                                />
                            </Card>
                        )}
                    </div>
                )}

                {stage === 'video' && hasVideo && lesson && (
                    <Card className="page-enter">
                        <CardTitle>Short video</CardTitle>
                        <div className="mt-3 space-y-4">
                            {lesson.videos.map((video) => (
                                <div key={video.id}>
                                    <div className="aspect-video w-full overflow-hidden rounded-2xl border border-line bg-black">
                                        <iframe
                                            src={video.embed_url}
                                            title={video.title}
                                            className="h-full w-full"
                                            allow="accelerometer; clipboard-write; encrypted-media; picture-in-picture"
                                            allowFullScreen
                                            loading="lazy"
                                        />
                                    </div>
                                    <p className="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted">
                                        <span>{video.title}</span>
                                        {video.author && <span>· {video.author}</span>}
                                        <span>· {formatDuration(video.duration_seconds)}</span>
                                        {video.source === 'auto' && (
                                            <span className="rounded-full bg-accent/25 px-2 py-0.5 font-bold text-[#8a6d00]">
                                                picked for this lesson
                                            </span>
                                        )}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <div className="mt-5">
                            <Button onClick={() => setStage('practice')}>Continue</Button>
                        </div>
                    </Card>
                )}

                {stage === 'notes' && (
                    <div className="space-y-5 page-enter">
                        <TopicNotebook
                            saveUrl={note.save_url}
                            initialDrawing={note.drawing}
                            updatedAt={note.updated_at}
                        />
                    </div>
                )}

                {stage === 'practice' && (
                    <div className="space-y-5 page-enter">
                        <Card>
                            <CardTitle>Progress</CardTitle>
                            <div className="mt-3">
                                <ProgressBar value={completionPercent} label="Completion" />
                            </div>
                            <ul className="mt-3 flex flex-wrap gap-2">
                                {completionSteps.map((step) => (
                                    <li key={step.label}>
                                        <Badge tone={step.done ? 'green' : 'gray'}>
                                            {step.done ? (
                                                <Check size={14} aria-hidden="true" />
                                            ) : (
                                                <Circle size={14} aria-hidden="true" />
                                            )}{' '}
                                            {step.label}
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        </Card>

                        {generation.error && <p role="alert" className="my-3 text-sm text-red-700">{generation.error}</p>}
                        {generating && <GenerationStatus status={generation.status} progress={generation.progress} elapsedSeconds={generation.elapsedSeconds} message={generation.message} label={generating === 'activity' ? 'Building your practice games…' : 'Preparing your topic quiz…'} />}
                        {!activity && canTake && <Card>
                            <CardTitle>Practice games</CardTitle>
                            <p className="my-3 text-sm text-muted">Build a varied challenge for {topic.title}. No saved questions needed.</p>
                            <Button loading={generating === 'activity'} disabled={generating !== null} onClick={() => prepare('activity')}>Start practice games</Button>
                        </Card>}
                        {(!evaluation || evaluation.question_count === 0) && canTake && <Card>
                            <CardTitle>Topic assessment</CardTitle>
                            <p className="my-3 text-sm text-muted">Your quiz is generated from this topic and graded automatically.</p>
                            <Button loading={generating === 'evaluation'} disabled={generating !== null} onClick={() => prepare('evaluation')}>Start topic quiz</Button>
                        </Card>}

                        {evaluation && evaluation.question_count > 0 && canTake && (
                            <Card>
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <CardTitle>{evaluation.title}</CardTitle>
                                        <p className="mt-1 text-sm text-muted">
                                            {evaluation.question_count} questions · pass at {evaluation.passing_score}%
                                            {localProgress.attempts_count > 0 &&
                                                ` · ${localProgress.attempts_count} attempt(s), best ${localProgress.best_score}%`}
                                        </p>
                                        {evaluation.instructions && (
                                            <p className="mt-1 text-sm text-muted">{evaluation.instructions}</p>
                                        )}
                                    </div>
                                    <Button loading={generating === 'evaluation'} disabled={generating !== null} onClick={() => prepare('evaluation')}>
                                        {localProgress.evaluation_completed ? 'Try again' : 'Start topic quiz'}
                                    </Button>
                                </div>
                            </Card>
                        )}

                        {activity && canTake && (
                            <ActivityGame
                                key={activity.id}
                                activity={{
                                    title: activity.title,
                                    instructions: activity.instructions,
                                    rounds: activity.rounds,
                                    flashcards: activity.flashcards,
                                    passing_percentage: activity.passing_percentage,
                                }}
                                submitUrl={`${baseUrl}/activity`}
                                initialBestScore={localProgress.activity_best_score}
                                initiallyCompleted={localProgress.activity_completed}
                                onResult={(completed, activityCompleted) => {
                                    setGameCompleted(activityCompleted || localProgress.activity_completed);
                                    setLocalProgress((current) => ({
                                        ...current,
                                        activity_completed: current.activity_completed || activityCompleted,
                                        completed: current.completed || completed,
                                    }));
                                }}
                            />
                        )}

                        <Card className="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <CardTitle>My notebook</CardTitle>
                                <p className="mt-1 text-sm text-muted">
                                    Work it out with a pen — your page is saved to this topic.
                                </p>
                            </div>
                            <Button variant="secondary" onClick={() => setStage('notes')}>
                                Open notebook
                            </Button>
                        </Card>

                        {localProgress.completed && (
                            <Card className="border-primary/40 bg-primary-light/60 page-enter">
                                <div className="text-center">
                                    <div aria-hidden="true" className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-accent/30 text-[#8a6d00]">
                                        <Trophy size={32} />
                                    </div>
                                    <h2 className="mt-2 text-xl font-bold text-ink">Topic complete!</h2>
                                    <p className="mt-1 text-sm text-muted">
                                        You finished {topic.title}. Review anytime from your progress page.
                                    </p>
                                    <div className="mt-5 flex flex-col items-center justify-center gap-3 sm:flex-row">
                                        {canTake && (
                                            <Link href={`${baseUrl}/evaluation`} className="w-full sm:w-auto">
                                                <Button variant="secondary" className="w-full sm:w-auto">
                                                    Practice again
                                                </Button>
                                            </Link>
                                        )}
                                        {navigation.next ? (
                                            <Link href={`/learn/${term.slug}/${navigation.next.slug}`} className="w-full sm:w-auto">
                                                <Button className="w-full sm:w-auto">
                                                    Next topic: {navigation.next.title}
                                                </Button>
                                            </Link>
                                        ) : (
                                            <Link href={`/learn/${term.slug}`} className="w-full sm:w-auto">
                                                <Button className="w-full sm:w-auto">Back to {term.name}</Button>
                                            </Link>
                                        )}
                                    </div>
                                </div>
                            </Card>
                        )}

                        {!localProgress.completed && navigation.next && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-line bg-white px-5 py-4">
                                <p className="text-sm text-muted">Finished this topic?</p>
                                <Link
                                    href={`/learn/${term.slug}/${navigation.next.slug}`}
                                    className="text-sm font-bold text-primary-dark hover:underline"
                                >
                                    Go to next topic{' '}
                                    <CaretRight size={14} aria-hidden="true" className="inline" />
                                </Link>
                            </div>
                        )}
                    </div>
                )}
            </div>

            <div className="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                {navigation.previous ? (
                    <Link
                        href={`/learn/${term.slug}/${navigation.previous.slug}`}
                        className="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-primary-dark"
                    >
                        <CaretLeft size={14} aria-hidden="true" /> {navigation.previous.title}
                    </Link>
                ) : (
                    <Link
                        href={`/learn/${term.slug}`}
                        className="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-primary-dark"
                    >
                        <CaretLeft size={14} aria-hidden="true" /> All topics
                    </Link>
                )}
                {navigation.next && (
                    <Link
                        href={`/learn/${term.slug}/${navigation.next.slug}`}
                        className="inline-flex items-center gap-1 text-sm font-semibold text-primary-dark hover:underline"
                    >
                        {navigation.next.title} <CaretRight size={14} aria-hidden="true" />
                    </Link>
                )}
            </div>
        </StudentLayout>
    );
}
