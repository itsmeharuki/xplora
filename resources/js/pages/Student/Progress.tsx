import { Books, CalendarBlank, Check, Circle, CircleNotch, ClipboardText, Target } from '@phosphor-icons/react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Card, { CardTitle } from '@/components/ui/Card';
import Pagination from '@/components/ui/Pagination';
import ProgressBar from '@/components/ui/ProgressBar';
import SearchBar from '@/components/ui/SearchBar';
import StatCard from '@/components/ui/StatCard';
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
    term_slug: string;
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

interface PageInfo {
    current_page: number;
    last_page: number;
    total: number;
}

export default function Progress({
    terms,
    topics,
    history,
    filters,
    terms_pagination,
    topics_pagination,
    history_pagination,
    summary,
}: {
    terms: TermRow[];
    topics: TopicRow[];
    history: HistoryRow[];
    filters: { search: string };
    terms_pagination: PageInfo;
    topics_pagination: PageInfo;
    history_pagination: PageInfo;
    summary: {
        topics_completed: number;
        topics_total: number;
        evaluations_taken: number;
        assessments_taken: number;
    };
}) {
    const [search, setSearch] = useState(filters.search);

    // One query drives all three lists; each keeps its own page number, and
    // paging one card leaves the others where they were.
    const goTo = (params: Record<string, number | string | undefined>) =>
        router.get(
            '/progress',
            {
                ...(filters.search ? { search: filters.search } : {}),
                ...(terms_pagination.current_page > 1 ? { terms_page: terms_pagination.current_page } : {}),
                ...(topics_pagination.current_page > 1 ? { page: topics_pagination.current_page } : {}),
                ...(history_pagination.current_page > 1 ? { history_page: history_pagination.current_page } : {}),
                ...params,
            },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <StudentLayout>
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
                <h1 className="text-2xl font-bold text-ink sm:text-3xl">Your progress</h1>
                <SearchBar
                    value={search}
                    onChange={setSearch}
                    onSearch={(value) => goTo({ search: value || undefined, page: undefined, history_page: undefined, terms_page: undefined })}
                    placeholder="Search topics or attempts…"
                    className="w-full sm:w-80"
                />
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
                    tone="neutral"
                />
                <StatCard
                    icon={ClipboardText}
                    value={summary.evaluations_taken}
                    label="Evaluations"
                    tone="accent"
                />
                <StatCard
                    icon={CalendarBlank}
                    value={summary.assessments_taken}
                    label="Assessments"
                    tone="neutral"
                />
            </div>

            <Card className="mb-6">
                <CardTitle>Term overview</CardTitle>
                {terms.length === 0 ? (
                    <EmptyState
                        title={filters.search ? 'No terms match your search' : 'No terms yet'}
                        description={filters.search ? 'Try a different keyword.' : 'Published terms will appear here.'}
                    />
                ) : (
                    <div className="mt-4 space-y-4">
                        {terms.map((term) => (
                            <ProgressBar
                                key={term.slug}
                                animated={term.percentage > 0}
                                label={`${term.name} · ${term.completed}/${term.total} topics`}
                                value={term.percentage}
                            />
                        ))}
                    </div>
                )}
                <Pagination
                    current={terms_pagination.current_page}
                    last={terms_pagination.last_page}
                    total={terms_pagination.total}
                    noun="terms"
                    onPage={(page) => goTo({ terms_page: page })}
                />
            </Card>

            <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Topics</CardTitle>
                    {topics.length === 0 ? (
                        <EmptyState
                            title={filters.search ? 'No topics match your search' : 'No topics yet'}
                            description={filters.search ? 'Try a different keyword.' : 'Start learning to see your topic status here.'}
                        />
                    ) : (
                        <ul className="mt-3 divide-y divide-line">
                            {topics.map((topic) => (
                                <li key={`${topic.term}-${topic.slug}`} className="flex items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <Link
                                            href={`/learn/${topic.term_slug}/${topic.slug}`}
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
                    <Pagination
                        current={topics_pagination.current_page}
                        last={topics_pagination.last_page}
                        total={topics_pagination.total}
                        noun="topics"
                        onPage={(page) => goTo({ page })}
                    />
                </Card>

                <Card>
                    <CardTitle>Attempt history</CardTitle>
                    {history.length === 0 ? (
                        <EmptyState
                            icon={ClipboardText}
                            title={filters.search ? 'No attempts match your search' : 'No attempts yet'}
                            description={
                                filters.search
                                    ? 'Try a different keyword.'
                                    : 'Complete an evaluation or assessment and your results will be saved here.'
                            }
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
                    <Pagination
                        current={history_pagination.current_page}
                        last={history_pagination.last_page}
                        total={history_pagination.total}
                        noun="attempts"
                        onPage={(page) => goTo({ history_page: page })}
                    />
                </Card>
            </div>
        </StudentLayout>
    );
}
