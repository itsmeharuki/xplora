import {
    ArrowClockwise,
    ArrowRight,
    BookOpen,
    CaretRight,
    CheckCircle,
    ClipboardText,
    Compass,
    Notebook,
    Sparkle,
    Timer,
} from '@phosphor-icons/react';
import { Link, usePage } from '@inertiajs/react';
import DashboardGuide from '@/components/DashboardGuide';
import Avatar from '@/components/ui/Avatar';
import StudyDoodle from '@/components/StudyDoodle';
import Badge from '@/components/ui/Badge';
import Card, { CardTitle } from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import ProgressRing from '@/components/ui/ProgressRing';
import StatCard from '@/components/ui/StatCard';
import { EmptyState } from '@/components/ui/States';
import StudentLayout from '@/layouts/StudentLayout';
import { cn, formatDate, greetingForNow, pluralize, relativeTime } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface TermProgress {
    locked: boolean;
    id: number;
    name: string;
    slug: string;
    completed: number;
    total: number;
    percentage: number;
}

interface ContinueTarget {
    term: { name: string; slug: string };
    topic: { title: string; slug: string };
    estimated_minutes: number;
}

interface ActivityItem {
    type: 'evaluation' | 'assessment' | 'completed';
    title: string;
    detail: string;
    at: string | null;
}

interface ReviewItem {
    title: string;
    slug: string;
    term: { name: string; slug: string };
    best_score: number;
    passing_score: number;
    completed: boolean;
}

interface AssessmentCard {
    lock_reason: string | null;
    id: number;
    title: string;
    term: { name: string; slug: string };
    question_count: number;
}

const activityMeta = {
    completed: {
        icon: CheckCircle,
        chip: 'bg-primary-light text-primary-dark',
        tone: 'green',
        label: 'Completed',
    },
    assessment: {
        icon: ClipboardText,
        chip: 'bg-accent/25 text-[#8a6d00]',
        tone: 'yellow',
        label: 'Assessment',
    },
    evaluation: {
        icon: Notebook,
        chip: 'bg-gray-100 text-muted',
        tone: 'gray',
        label: 'Topic quiz',
    },
} as const;

export default function Dashboard({
    welcome,
    terms,
    continue: continueTarget,
    recentActivity,
    needsReview,
    assessments,
}: {
    welcome: string;
    terms: TermProgress[];
    continue: ContinueTarget | null;
    recentActivity: ActivityItem[];
    needsReview: ReviewItem[];
    assessments: AssessmentCard[];
}) {
    const user = usePage<SharedProps>().props.auth.user;
    const canTake = user?.can_take_quizzes ?? true;

    const topicsCompleted = terms.reduce((sum, term) => sum + term.completed, 0);
    const topicsTotal = terms.reduce((sum, term) => sum + term.total, 0);
    const topicsLeft = Math.max(0, topicsTotal - topicsCompleted);
    const overall = topicsTotal > 0 ? Math.round((topicsCompleted / topicsTotal) * 100) : 0;
    const isFirstVisit = topicsCompleted === 0 && recentActivity.length === 0;
    const learningHref = continueTarget && topicsLeft > 0
        ? `/learn/${continueTarget.term.slug}/${continueTarget.topic.slug}`
        : '/learn';

    const summary =
        topicsTotal === 0
            ? 'Your lessons will show up here as soon as they are published.'
            : topicsLeft === 0
              ? 'Every topic is complete — outstanding work!'
              : `You have finished ${topicsCompleted} of ${topicsTotal} topics. Keep the momentum going.`;

    const today = new Date().toLocaleDateString(undefined, {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    });

    return (
        <StudentLayout>
            <div className="space-y-7">
                {/* Greeting */}
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex min-w-0 items-center gap-3.5">
                        <Avatar
                            avatar={user?.avatar}
                            name={welcome}
                            size="lg"
                            className="hidden sm:inline-flex"
                        />
                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-primary-dark">
                                {greetingForNow()},
                            </p>
                            <h1 className="break-words text-2xl font-bold text-ink sm:text-3xl">
                                {welcome}
                            </h1>
                            <p className="mt-1 text-sm leading-relaxed text-muted">{summary}</p>
                        </div>
                    </div>
                    <div className="hidden shrink-0 items-center gap-2 text-sm font-semibold text-muted md:flex">
                        <Sparkle size={16} weight="fill" className="text-accent" aria-hidden="true" />
                        {today}
                    </div>
                </header>

                {/* Continue Learning — hero */}
                <section aria-labelledby="continue-heading">
                    <div className="study-banner relative overflow-hidden rounded-3xl p-6 sm:p-8">
                        {/* Decorative shapes */}
                        <div
                            aria-hidden="true"
                            className="float-doodle pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full border-2 border-dashed border-white/20 bg-white/10"
                        />
                        <div
                            aria-hidden="true"
                            className="float-doodle pointer-events-none absolute -bottom-16 right-24 h-32 w-32 rounded-3xl border-2 border-white/15 bg-accent/15"
                            style={{ animationDelay: '-2.5s' }}
                        />
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute -left-16 top-1/3 h-32 w-32 rounded-full bg-white/5 blur-xl"
                        />

                        <div className="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                            <div className="min-w-0 flex-1">
                                <p className="text-[11px] font-medium uppercase tracking-[0.16em] text-white/70">
                                    {topicsTotal > 0 && topicsLeft === 0 ? 'All topics completed' : isFirstVisit ? 'Start learning' : 'Continue learning'}
                                </p>
                                {continueTarget && topicsLeft > 0 ? (
                                    <>
                                        <h2
                                            id="continue-heading"
                                            className="mt-3 break-words text-2xl font-normal sm:text-3xl"
                                        >
                                            {continueTarget.topic.title}
                                        </h2>
                                        <div className="mt-3 flex flex-wrap items-center gap-2">
                                            <span className="inline-flex max-w-full items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-white/95">
                                                <Compass size={14} className="shrink-0" aria-hidden="true" />
                                                <span className="min-w-0 break-words">{continueTarget.term.name}</span>
                                            </span>
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold text-white/95">
                                                <Timer size={14} aria-hidden="true" />
                                                About {continueTarget.estimated_minutes} min
                                            </span>
                                        </div>
                                    </>
                                ) : topicsTotal > 0 && topicsLeft > 0 ? (
                                    <h2 id="continue-heading" className="mt-3 text-2xl font-normal sm:text-3xl">Waiting for your teacher to unlock a term</h2>
                                ) : topicsTotal > 0 ? (
                                    <h2 id="continue-heading" className="mt-3 text-2xl font-normal sm:text-3xl">You finished every topic!</h2>
                                ) : (
                                    <h2 id="continue-heading" className="mt-3 text-2xl font-normal sm:text-3xl">Your lessons are coming soon</h2>
                                )}

                                <p className="mt-3 max-w-xl text-sm leading-relaxed text-white/90">
                                    {!continueTarget && topicsLeft > 0
                                        ? 'Terms are locked until your teacher opens them for your section. Check the term list below for availability.'
                                        : topicsTotal === 0
                                        ? 'Your teacher will let you know when lessons are published. You can explore Lessons or update your profile while you wait.'
                                        : topicsLeft === 0
                                          ? 'Revisit any lesson, review your scores below, or try a term assessment when you are ready.'
                                          : 'Open this topic, read the lesson, then finish its evaluation (topic quiz) and any mini-game. Your progress is saved automatically.'}
                                </p>

                                <Link
                                    href={learningHref}
                                    className="action-control group mt-5 bg-white py-3 text-primary-dark shadow-card hover:bg-primary-light focus-visible:outline-white"
                                >
                                    {topicsTotal > 0 && topicsLeft === 0 ? 'Revisit lessons' : continueTarget ? isFirstVisit ? 'Start this lesson' : 'Open next lesson' : 'Explore lessons'}
                                    <ArrowRight
                                        size={16}
                                        weight="duotone"
                                        aria-hidden="true"
                                        className="transition-transform duration-300 group-hover:translate-x-1"
                                    />
                                </Link>
                                <Link href="/progress" className="mt-3 flex min-h-11 w-fit items-center gap-2 text-sm font-semibold text-white underline underline-offset-4 focus-visible:outline-white">
                                    View my progress & scores
                                    <CaretRight size={16} aria-hidden="true" />
                                </Link>
                            </div>

                            <StudyDoodle className="hidden h-32 w-44 shrink-0 lg:block" />

                            {topicsTotal > 0 && (
                                <ProgressRing
                                    value={overall}
                                    size={116}
                                    stroke={10}
                                    label={`${overall}% of all topics completed`}
                                    className="self-center sm:self-auto"
                                    trackClassName="stroke-white/20"
                                >
                                    <span className="font-sans text-2xl font-bold leading-none tabular-nums">{overall}%</span>
                                    <span className="mt-1 text-[11px] font-semibold uppercase tracking-wide text-white/75">
                                        Complete
                                    </span>
                                </ProgressRing>
                            )}
                        </div>
                    </div>
                </section>

                <DashboardGuide title="New here? How to complete a topic" defaultOpen={isFirstVisit} steps={[
                    { title: 'Open a lesson', description: 'Use the suggested lesson above, or choose a term and topic in Lessons.', href: '/learn', action: 'Browse lessons' },
                    { title: 'Read, then practice', description: 'Read each lesson step to unlock practice. Finish the evaluation (topic quiz) and any mini-game.' },
                    { title: 'See your progress', description: 'Completed topics and scores appear in My progress. Term assessments cover several topics.', href: '/progress', action: 'Open my progress' },
                ]} />

                {/* At-a-glance metrics */}
                <section aria-label="Learning at a glance">
                    <div className="stagger-enter grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                        <StatCard
                            icon={BookOpen}
                            value={topicsTotal > 0 ? `${topicsCompleted}/${topicsTotal}` : '0'}
                            label="Topics done"
                            tone="primary"
                            hint={topicsTotal > 0 ? `${overall}% of the course` : undefined}
                            href="/progress"
                        />
                        <StatCard
                            icon={Timer}
                            value={topicsLeft}
                            label="Topics left"
                            tone={topicsLeft === 0 && topicsTotal > 0 ? 'primary' : 'neutral'}
                            hint={topicsLeft === 0 && topicsTotal > 0 ? 'All caught up' : undefined}
                            href="/learn"
                        />
                        <StatCard
                            icon={ArrowClockwise}
                            value={needsReview.length}
                            label="To review"
                            tone={needsReview.length > 0 ? 'accent' : 'neutral'}
                            hint={needsReview.length > 0 ? 'Worth another look' : 'Nothing pending'}
                            href={needsReview.length > 0 ? '#review-section' : '/progress'}
                        />
                        <StatCard
                            icon={ClipboardText}
                            value={assessments.filter((assessment) => !assessment.lock_reason).length}
                            label="Term assessments"
                            tone="primary"
                            hint={assessments.some((assessment) => !assessment.lock_reason) ? 'Available term tests' : 'Complete lessons to unlock'}
                            href="#assessment-section"
                        />
                    </div>
                </section>

                <div className="stagger-enter grid gap-6 lg:grid-cols-5">
                    {/* Your progress */}
                    <section aria-labelledby="progress-heading" className="min-w-0 lg:col-span-3">
                        <Card className="h-full">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle id="progress-heading">Your progress</CardTitle>
                                <Link href="/progress" className="inline-flex min-h-11 items-center text-sm font-semibold text-primary-dark underline underline-offset-4">View all scores</Link>
                            </div>
                            <p className="mt-1 text-sm text-muted">Choose a term below to open its topics.</p>
                            {terms.length === 0 ? (
                                <EmptyState
                                    title="No terms available yet"
                                    description="Terms will appear here once they are published."
                                />
                            ) : (
                                <div className="mt-5 space-y-2">
                                    {terms.map((term) => (
                                        <Link
                                            key={term.id}
                                            as="button"
                                            disabled={term.locked}
                                            href={`/learn/${term.slug}`}
                                            className="group flex w-full items-center gap-4 rounded-2xl border border-transparent px-3 py-3 text-left transition hover:border-line hover:bg-canvas disabled:cursor-not-allowed"
                                        >
                                            <span className="min-w-0 flex-1">
                                                <ProgressBar
                                                    animated={term.percentage > 0}
                                                    label={`${term.name} · ${term.completed}/${term.total} topics`}
                                                    value={term.percentage}
                                                />
                                            </span>
                                            <span className="shrink-0 text-xs font-semibold text-primary-dark">{term.locked ? 'Locked · Await teacher' : 'View topics'}</span>
                                            <CaretRight
                                                size={16}
                                                weight="duotone"
                                                aria-hidden="true"
                                                className="shrink-0 text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark"
                                            />
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </Card>
                    </section>

                    {/* Needs review */}
                    <section id="review-section" tabIndex={-1} aria-labelledby="review-heading" className="min-w-0 scroll-mt-36 lg:col-span-2">
                        <Card className="h-full">
                            <CardTitle id="review-heading">Needs review</CardTitle>
                            {needsReview.length === 0 ? (
                                <EmptyState
                                    icon={CheckCircle}
                                    title="No topics need review yet"
                                    description="If a quiz score is below its passing score, you can reopen the lesson here and practice again."
                                    className="mt-3 py-8"
                                />
                            ) : (
                                <ul className="mt-4 space-y-2">
                                    {needsReview.slice(0, 5).map((item) => {
                                        const gap = item.passing_score - item.best_score;
                                        const tone = gap > 20 ? 'danger' : 'accent';

                                        return (
                                            <li key={`${item.term.slug}-${item.slug}`}>
                                                <Link
                                                    href={`/learn/${item.term.slug}/${item.slug}`}
                                                    className="group block rounded-2xl border border-line px-4 py-3 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card"
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <span
                                                            className={cn(
                                                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl',
                                                                tone === 'danger'
                                                                    ? 'bg-red-50 text-red-600'
                                                                    : 'bg-accent/25 text-[#8a6d00]',
                                                            )}
                                                        >
                                                            <ArrowClockwise
                                                                size={18}
                                                                weight="duotone"
                                                                aria-hidden="true"
                                                            />
                                                        </span>
                                                        <span className="min-w-0 flex-1">
                                                            <span className="block truncate text-sm font-semibold text-ink">
                                                                {item.title}
                                                            </span>
                                                            <span className="block truncate text-xs text-muted">
                                                                {item.term.name}
                                                            </span>
                                                        </span>
                                                        <span className="shrink-0 text-right">
                                                            <span className="block text-sm font-bold text-ink">
                                                                {item.best_score}%
                                                            </span>
                                                            <span className="block text-[11px] text-muted">
                                                                pass {item.passing_score}%
                                                            </span>
                                                        </span>
                                                        <CaretRight
                                                            size={16}
                                                            weight="duotone"
                                                            aria-hidden="true"
                                                            className="shrink-0 text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark"
                                                        />
                                                    </div>
                                                    <div className="mt-2.5">
                                                        <ProgressBar
                                                            animated
                                                            showValue={false}
                                                            tone={tone}
                                                            value={(item.best_score / Math.max(1, item.passing_score)) * 100}
                                                        />
                                                    </div>
                                                </Link>
                                            </li>
                                        );
                                    })}
                                    {needsReview.length > 5 && (
                                        <li className="pt-1 text-center text-xs font-semibold text-muted">
                                            <Link href="/progress" className="inline-flex min-h-11 items-center text-primary-dark underline underline-offset-4">View scores for {needsReview.length - 5} more topics</Link>
                                        </li>
                                    )}
                                </ul>
                            )}
                        </Card>
                    </section>
                </div>

                <div className="stagger-enter grid gap-6 lg:grid-cols-2">
                    {/* Recent activity */}
                    <section aria-labelledby="activity-heading" className="min-w-0">
                        <Card className="h-full">
                            <CardTitle id="activity-heading">Recent activity</CardTitle>
                            {recentActivity.length === 0 ? (
                                <EmptyState
                                    icon={Compass}
                                    title="Your learning history starts here"
                                    description="Completed topics and submitted quizzes will appear here. Start with the suggested lesson above."
                                    className="mt-3 py-8"
                                />
                            ) : (
                                <ol className="relative mt-4">
                                    <span
                                        aria-hidden="true"
                                        className="absolute bottom-3 left-[19px] top-3 w-px bg-line"
                                    />
                                    {recentActivity.map((item, index) => {
                                        const meta = activityMeta[item.type];
                                        const Icon = meta.icon;

                                        return (
                                            <li
                                                key={`${item.type}-${index}`}
                                                className="relative flex items-start gap-3 py-2.5"
                                            >
                                                <span
                                                    className={cn(
                                                        'z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ring-4 ring-white',
                                                        meta.chip,
                                                    )}
                                                >
                                                    <Icon size={18} weight="duotone" aria-hidden="true" />
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-semibold text-ink">
                                                        {item.title}
                                                    </p>
                                                    <p className="text-xs leading-relaxed text-muted">
                                                        {item.detail}
                                                    </p>
                                                </div>
                                                <div className="flex shrink-0 flex-col items-end gap-1 text-right">
                                                    <Badge tone={meta.tone}>{meta.label}</Badge>
                                                    <span
                                                        className="text-[11px] text-muted"
                                                        title={formatDate(item.at)}
                                                    >
                                                        {relativeTime(item.at)}
                                                    </span>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ol>
                            )}
                        </Card>
                    </section>

                    {/* Term assessments — administrators check work instead of taking it */}
                    <section id="assessment-section" tabIndex={-1} aria-labelledby="assessments-heading" className="min-w-0 scroll-mt-36">
                        <Card className="h-full">
                            <CardTitle id="assessments-heading">
                                {canTake ? 'Term assessments' : 'Checking students'}
                            </CardTitle>
                            {canTake && <p className="mt-2 text-sm leading-relaxed text-muted">Complete every topic in a term to unlock its lesson-based assessment.</p>}
                            {!canTake ? (
                                <EmptyState
                                    icon={ClipboardText}
                                    title="Not for administrator accounts"
                                    description="Assessments, evaluations and mini-games are for students. Review their submissions from the Students area instead."
                                    className="mt-3 py-8"
                                    action={
                                        <Link
                                            href="/admin/students"
                                            className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full bg-primary-dark px-6 py-3 text-sm font-bold text-white shadow-soft transition hover:bg-primary-dark/90"
                                        >
                                            Review student progress
                                        </Link>
                                    }
                                />
                            ) : assessments.length === 0 ? (
                                <EmptyState
                                    icon={ClipboardText}
                                    title="No assessments yet"
                                    description="Term assessments will appear here once published."
                                    className="mt-3 py-8"
                                />
                            ) : (
                                <ul className="mt-4 space-y-2">
                                    {assessments.map((assessment) => (
                                        <li key={assessment.id}>
                                            <Link
                                                href={`/assessments/${assessment.id}`}
                                                as="button"
                                                disabled={assessment.lock_reason !== null}
                                                className="group flex w-full items-center gap-3 rounded-2xl border border-line px-4 py-3 text-left transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card disabled:cursor-not-allowed disabled:opacity-60"
                                            >
                                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary-dark transition-transform duration-300 group-hover:scale-105">
                                                    <ClipboardText
                                                        size={20}
                                                        weight="duotone"
                                                        aria-hidden="true"
                                                    />
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block break-words text-sm font-semibold text-ink">
                                                        {assessment.title}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted">
                                                        {assessment.term.name} ·{' '}
                                                        {pluralize(
                                                            assessment.question_count,
                                                            'question',
                                                        )}
                                                    </span>
                                                    {assessment.lock_reason && <span className="mt-1 block text-xs text-muted">{assessment.lock_reason}</span>}
                                                </span>
                                                <span className="shrink-0 text-xs font-bold text-primary-dark">
                                                    {assessment.lock_reason ? 'Locked' : 'Open test'}
                                                </span>
                                                <CaretRight
                                                    size={16}
                                                    weight="duotone"
                                                    aria-hidden="true"
                                                    className="shrink-0 text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark"
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </section>
                </div>
            </div>
        </StudentLayout>
    );
}
