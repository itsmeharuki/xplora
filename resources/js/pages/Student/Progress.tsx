import { Books, CalendarBlank, Check, Circle, CircleNotch, ClipboardText, Target } from '@phosphor-icons/react';
import type { IconProps } from '@phosphor-icons/react';
import { Link } from '@inertiajs/react';
import type { ComponentType } from 'react';
import Badge from '@/components/ui/Badge';
import Card, { CardTitle } from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import { EmptyState } from '@/components/ui/States';
import StudentLayout from '@/layouts/StudentLayout';
import { cn, formatDate } from '@/lib/utils';

interface TermRow {
    name: string;
    slug: string;
    completed: number;
    total: number;
    percentage: number;
}

interface TopicRow {
    title: string;
    slug: string;
    term: string;
    status: 'completed' | 'in_progress' | 'not_started';
    best_score: number;
    attempts: number;
    last_activity_at: string | null;
}

interface HistoryRow {
    id: number;
    kind: 'evaluation' | 'assessment';
    title: string;
    percentage: number;
    passed: boolean;
    submitted_at: string | null;
}

export default function Progress({
    terms,
    topics,
    history,
    summary,
}: {
    terms: TermRow[];
    topics: TopicRow[];
    history: HistoryRow[];
    summary: {
        topics_completed: number;
        topics_total: number;
        evaluations_taken: number;
        assessments_taken: number;
    };
}) {
    return (
        <StudentLayout>
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-ink sm:text-3xl">Your progress</h1>
            </div>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
                <StatCard
                    icon={Target}
                    value={`${summary.topics_completed}/${summary.topics_total}`}
                    label="Topics done"
                />
                <StatCard
                    icon={Books}
                    value={summary.topics_total - summary.topics_completed}
                    label="Topics left"
                />
                <StatCard
                    icon={ClipboardText}
                    value={summary.evaluations_taken}
                    label="Evaluations"
                />
                <StatCard
                    icon={CalendarBlank}
                    value={summary.assessments_taken}
                    label="Assessments"
                />
            </div>

            <Card className="mb-6">
                <CardTitle>Term overview</CardTitle>
                {terms.length === 0 ? (
                    <EmptyState title="No terms yet" description="Published terms will appear here." />
                ) : (
                    <div className="mt-4 space-y-4">
                        {terms.map((term) => (
                            <ProgressBar
                                key={term.slug}
                                label={`${term.name} · ${term.completed}/${term.total} topics`}
                                value={term.percentage}
                            />
                        ))}
                    </div>
                )}
            </Card>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Topics</CardTitle>
                    {topics.length === 0 ? (
                        <EmptyState title="No topics yet" description="Start learning to see your topic status here." />
                    ) : (
                        <ul className="mt-3 divide-y divide-line">
                            {topics.map((topic) => (
                                <li key={`${topic.term}-${topic.slug}`} className="flex items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <Link
                                            href={`/learn/${terms.find((term) => term.name === topic.term)?.slug ?? ''}/${topic.slug}`}
                                            className="block font-semibold text-ink hover:text-primary-dark"
                                        >
                                            {topic.title}
                                        </Link>
                                        <p className="text-xs text-muted">
                                            {topic.term}
                                            {topic.attempts > 0 && ` · best ${topic.best_score}%`}
                                        </p>
                                    </div>
                                    <Badge
                                        tone={
                                            topic.status === 'completed'
                                                ? 'green'
                                                : topic.status === 'in_progress'
                                                  ? 'yellow'
                                                  : 'gray'
                                        }
                                    >
                                        {topic.status === 'completed' ? (
                                            <>
                                                <Check size={14} aria-hidden="true" /> Completed
                                            </>
                                        ) : topic.status === 'in_progress' ? (
                                            <>
                                                <CircleNotch size={14} aria-hidden="true" /> In progress
                                            </>
                                        ) : (
                                            <>
                                                <Circle size={14} aria-hidden="true" /> Not started
                                            </>
                                        )}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card>
                    <CardTitle>Attempt history</CardTitle>
                    {history.length === 0 ? (
                        <EmptyState
                            title="No attempts yet"
                            description="Complete an evaluation or assessment and your results will be saved here."
                        />
                    ) : (
                        <ul className="mt-3 divide-y divide-line">
                            {history.map((row) => (
                                <li key={`${row.kind}-${row.id}`} className="flex items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold text-ink">{row.title}</p>
                                        <p className="text-xs text-muted">
                                            {row.kind === 'assessment' ? 'Assessment' : 'Evaluation'} ·{' '}
                                            {formatDate(row.submitted_at)}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span
                                            className={cn(
                                                'text-sm font-bold',
                                                row.passed ? 'text-primary-dark' : 'text-muted',
                                            )}
                                        >
                                            {row.percentage}%
                                        </span>
                                        <Badge tone={row.passed ? 'green' : 'yellow'}>{row.passed ? 'Passed' : 'Review'}</Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </StudentLayout>
    );
}

function StatCard({
    icon: Icon,
    value,
    label,
}: {
    icon: ComponentType<IconProps>;
    value: number | string;
    label: string;
}) {
    return (
        <div className="flex items-center gap-3 rounded-3xl border border-line bg-white p-4 shadow-card">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-primary-light text-primary-dark">
                <Icon size={20} aria-hidden="true" />
            </span>
            <span className="min-w-0">
                <span className="block text-lg font-bold leading-tight text-ink">{value}</span>
                <span className="block truncate text-xs font-medium text-muted">{label}</span>
            </span>
        </div>
    );
}
