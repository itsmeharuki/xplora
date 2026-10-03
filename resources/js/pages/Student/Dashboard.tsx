import {
    CaretRight,
    CheckCircle,
    ClipboardText,
    Notebook,
    Target,
} from '@phosphor-icons/react';
import { Link } from '@inertiajs/react';
import Badge from '@/components/ui/Badge';
import Card, { CardTitle } from '@/components/ui/Card';
import { EmptyState } from '@/components/ui/States';
import ProgressBar from '@/components/ui/ProgressBar';
import StudentLayout from '@/layouts/StudentLayout';
import { cn, formatDate, greetingForNow } from '@/lib/utils';

interface TermProgress {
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
    id: number;
    title: string;
    term: { name: string; slug: string };
    question_count: number;
}

const activityIcon = {
    completed: CheckCircle,
    assessment: ClipboardText,
    evaluation: Notebook,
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
    const topicsCompleted = terms.reduce((sum, term) => sum + term.completed, 0);
    const topicsTotal = terms.reduce((sum, term) => sum + term.total, 0);

    return (
        <StudentLayout>
            <div className="space-y-7">
                {/* Greeting */}
                <header>
                    <p className="text-sm font-semibold text-primary-dark">{greetingForNow()},</p>
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">{welcome}</h1>
                </header>

                {/* Continue Learning — hero */}
                <section aria-labelledby="continue-heading">
                    <div className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-dark via-primary to-primary-dark p-5 text-white shadow-soft sm:p-7">
                        {/* Decorative shapes */}
                        <div aria-hidden="true" className="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-white/10" />
                        <div aria-hidden="true" className="pointer-events-none absolute -bottom-14 right-24 h-28 w-28 rounded-full bg-white/10" />

                        <div className="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                            <div className="min-w-0">
                                <p className="text-xs font-bold uppercase tracking-wide text-white/75">
                                    Continue learning
                                </p>
                                {continueTarget ? (
                                    <>
                                        <h2 id="continue-heading" className="mt-3 text-xl font-bold sm:text-2xl">
                                            {continueTarget.topic.title}
                                        </h2>
                                        <p className="mt-1.5 text-sm leading-relaxed text-white/85">
                                            {continueTarget.term.name} · about {continueTarget.estimated_minutes} min
                                        </p>
                                    </>
                                ) : (
                                    <p id="continue-heading" className="mt-3 text-sm leading-relaxed text-white/85">
                                        No topics published yet. Your next lesson will appear here once content
                                        is ready.
                                    </p>
                                )}
                            </div>
                            {continueTarget ? (
                                <Link
                                    href={`/learn/${continueTarget.term.slug}/${continueTarget.topic.slug}`}
                                    className="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-1.5 rounded-full bg-white px-6 py-3 text-sm font-bold text-primary-dark shadow-soft transition hover:bg-white/90 sm:w-auto"
                                >
                                    Continue
                                    <CaretRight size={16} aria-hidden="true" />
                                </Link>
                            ) : (
                                <Link
                                    href="/learn"
                                    className="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-1.5 rounded-full bg-white px-6 py-3 text-sm font-bold text-primary-dark shadow-soft transition hover:bg-white/90 sm:w-auto"
                                >
                                    Browse topics
                                    <CaretRight size={16} aria-hidden="true" />
                                </Link>
                            )}
                        </div>
                    </div>
                </section>

                <div className="grid gap-6 lg:grid-cols-5">
                    {/* Your progress */}
                    <section aria-labelledby="progress-heading" className="lg:col-span-3">
                        <Card className="h-full">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle id="progress-heading">Your progress</CardTitle>
                                {topicsTotal > 0 && (
                                    <span className="text-sm font-semibold text-primary-dark">
                                        {topicsCompleted} / {topicsTotal} topics completed
                                    </span>
                                )}
                            </div>
                            {terms.length === 0 ? (
                                <EmptyState
                                    title="No terms available yet"
                                    description="Terms will appear here once they are published."
                                />
                            ) : (
                                <div className="mt-4 space-y-4">
                                    {terms.map((term) => (
                                        <Link key={term.id} href={`/learn/${term.slug}`} className="group block">
                                            <ProgressBar
                                                label={`${term.name} · ${term.completed}/${term.total} topics`}
                                                value={term.percentage}
                                            />
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </Card>
                    </section>

                    {/* Needs review */}
                    <section aria-labelledby="review-heading" className="lg:col-span-2">
                        <Card className="h-full">
                            <CardTitle id="review-heading">Needs review</CardTitle>
                            {needsReview.length === 0 ? (
                                <EmptyState
                                    title="All caught up"
                                    description="Topics you struggle with will be suggested here."
                                    className="py-8"
                                />
                            ) : (
                                <ul className="mt-3 space-y-2">
                                    {needsReview.slice(0, 5).map((item) => (
                                        <li key={`${item.term.slug}-${item.slug}`}>
                                            <Link
                                                href={`/learn/${item.term.slug}/${item.slug}`}
                                                className="flex items-center gap-3 rounded-2xl border border-line px-4 py-3 transition hover:border-primary hover:bg-canvas"
                                            >
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-[#8a6d00]">
                                                    <Target size={18} aria-hidden="true" />
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-semibold text-ink">
                                                        {item.title}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted">
                                                        {item.term.name}
                                                    </span>
                                                </span>
                                                <span className="shrink-0 text-sm font-bold text-primary-dark">
                                                    {item.best_score}%
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </section>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    {/* Recent activity */}
                    <section aria-labelledby="activity-heading">
                        <Card className="h-full">
                            <CardTitle id="activity-heading">Recent activity</CardTitle>
                            {recentActivity.length === 0 ? (
                                <EmptyState
                                    title="Nothing here yet"
                                    description="Finish a lesson or evaluation and it will show up here."
                                />
                            ) : (
                                <ul className="mt-3 divide-y divide-line">
                                    {recentActivity.map((item, index) => {
                                        const Icon = activityIcon[item.type];
                                        return (
                                            <li key={index} className="flex items-start justify-between gap-3 py-3">
                                                <div className="flex min-w-0 items-start gap-3">
                                                    <span
                                                        className={cn(
                                                            'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl',
                                                            item.type === 'completed'
                                                                ? 'bg-primary-light text-primary-dark'
                                                                : 'bg-gray-100 text-muted',
                                                        )}
                                                    >
                                                        <Icon size={18} aria-hidden="true" />
                                                    </span>
                                                    <div className="min-w-0">
                                                        <p className="text-sm font-semibold text-ink">{item.title}</p>
                                                        <p className="text-sm leading-relaxed text-muted">{item.detail}</p>
                                                    </div>
                                                </div>
                                                <div className="flex shrink-0 flex-col items-end gap-1">
                                                    <Badge tone={item.type === 'completed' ? 'green' : 'gray'}>
                                                        {item.type === 'completed'
                                                            ? 'Completed'
                                                            : item.type === 'assessment'
                                                              ? 'Assessment'
                                                              : 'Evaluation'}
                                                    </Badge>
                                                    <span className="text-xs text-muted">
                                                        {formatDate(item.at)}
                                                    </span>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </Card>
                    </section>

                    {/* Term assessments */}
                    <section aria-labelledby="assessments-heading">
                        <Card className="h-full">
                            <CardTitle id="assessments-heading">Term assessments</CardTitle>
                            {assessments.length === 0 ? (
                                <EmptyState
                                    title="No assessments yet"
                                    description="Term assessments will appear here once published."
                                />
                            ) : (
                                <ul className="mt-3 space-y-2">
                                    {assessments.map((assessment) => (
                                        <li key={assessment.id}>
                                            <Link
                                                href={`/assessments/${assessment.id}`}
                                                className="flex items-center gap-3 rounded-2xl border border-line px-4 py-3 transition hover:border-primary hover:bg-canvas"
                                            >
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary-light text-primary-dark">
                                                    <ClipboardText size={18} aria-hidden="true" />
                                                </span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-semibold text-ink">
                                                        {assessment.title}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted">
                                                        {assessment.term.name} · {assessment.question_count}{' '}
                                                        questions
                                                    </span>
                                                </span>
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
