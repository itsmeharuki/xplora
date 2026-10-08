import { CaretLeft, CaretRight, Check, Circle, Trophy } from '@phosphor-icons/react';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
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
            },
        );
    };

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
                    {visibleStages.map((item, index) => (
                        <button
                            key={item}
                            type="button"
                            onClick={() => setStage(item)}
                            aria-current={stage === item ? 'step' : undefined}
                            className={cn(
                                'rounded-full px-4 py-1.5 text-xs font-bold capitalize transition',
                                stage === item
                                    ? 'bg-primary-dark text-white'
                                    : index < stageIndex
                                      ? 'bg-primary-light text-primary-dark'
                                      : 'bg-white text-muted border border-line',
                            )}
                        >
                            {item === 'done' ? 'complete' : item}
                        </button>
                    ))}
                </div>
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
                        {lesson ? (
                            <Card>
                                <CardTitle>{lesson.title}</CardTitle>
                                {lesson.introduction && <p className="mt-2 text-muted">{lesson.introduction}</p>}

                                <div className="mt-5 space-y-5">
                                    {lesson.sections.length === 0 && (
                                        <EmptyState
                                            title="Lesson content coming soon"
                                            description="Your teacher has not published any sections for this topic yet."
                                        />
                                    )}
                                    {lesson.sections.map((section, index) => (
                                        <section key={section.id} className="rounded-2xl bg-canvas p-4 sm:p-5">
                                            <p className="text-xs font-bold uppercase tracking-wide text-primary-dark">
                                                Step {index + 1}
                                            </p>
                                            {section.title && <h3 className="mt-1 font-bold text-ink">{section.title}</h3>}
                                            <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-ink">
                                                {section.body}
                                            </p>
                                        </section>
                                    ))}
                                </div>

                                <div className="mt-6">
                                    <Button
                                        onClick={markLessonViewed}
                                        loading={false}
                                    >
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

                        {evaluation && canTake && (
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
                                    <Link
                                        href={`${baseUrl}/evaluation`}
                                        className="inline-flex min-h-11 items-center justify-center rounded-full bg-primary-dark px-6 py-3 text-sm font-bold text-white shadow-soft transition hover:bg-primary-dark/90"
                                    >
                                        {localProgress.evaluation_completed ? 'Try again' : 'Start evaluation'}
                                    </Link>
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
                                    passing_percentage: activity.passing_percentage,
                                }}
                                submitUrl={`${baseUrl}/activity`}
                                initialBestScore={localProgress.activity_best_score}
                                initiallyCompleted={localProgress.activity_completed}
                                onResult={(completed) => {
                                    setGameCompleted(completed || localProgress.activity_completed);
                                    setLocalProgress((current) => ({
                                        ...current,
                                        activity_completed: current.activity_completed || completed,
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
