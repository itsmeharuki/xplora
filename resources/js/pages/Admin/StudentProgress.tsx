import {
    Books,
    CaretRight,
    CheckCircle,
    ClipboardText,
    Eye,
    Target,
    UsersThree,
} from '@phosphor-icons/react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Avatar from '@/components/ui/Avatar';
import Badge from '@/components/ui/Badge';
import Card, { CardTitle } from '@/components/ui/Card';
import Pagination from '@/components/ui/Pagination';
import ProgressBar from '@/components/ui/ProgressBar';
import SearchBar from '@/components/ui/SearchBar';
import StatCard from '@/components/ui/StatCard';
import { EmptyState } from '@/components/ui/States';
import AdminLayout from '@/layouts/AdminLayout';
import TeacherLayout from '@/layouts/TeacherLayout';
import { cn, formatDate, pluralize, relativeTime } from '@/lib/utils';

interface StudentInfo {
    id: number;
    name: string;
    username: string;
    avatar: string | null;
    grade_level: string | null;
    section: string | null;
}

interface TopicRow {
    title: string;
    started: boolean;
    completed: boolean;
    attempts: number;
    best_score: number;
}

interface TermBlock {
    name: string;
    completed: number;
    total: number;
    percentage: number;
    topics: TopicRow[];
}

interface AttemptRow {
    id: number;
    title: string;
    percentage: number;
    passed: boolean;
    submitted_at: string | null;
    url: string;
}

interface PageInfo {
    current_page: number;
    last_page: number;
    total: number;
}

export default function StudentProgress({
    viewer = 'admin',
    student,
    terms,
    evaluationAttempts,
    assessmentAttempts,
    filters,
    terms_pagination,
    evaluations_pagination,
    assessments_pagination,
    summary,
}: {
    /** Teachers get the teacher shell, administrators the admin shell. */
    viewer?: 'admin' | 'teacher';
    student: StudentInfo;
    terms: TermBlock[];
    evaluationAttempts: AttemptRow[];
    assessmentAttempts: AttemptRow[];
    filters: { search: string };
    terms_pagination: PageInfo;
    evaluations_pagination: PageInfo;
    assessments_pagination: PageInfo;
    summary: {
        completed_topics: number;
        topics_total: number;
        evaluations_taken: number;
        assessments_taken: number;
        average_score: number | null;
    };
}) {
    const backHref = viewer === 'teacher' ? '/teacher' : '/admin/students';
    const backLabel = viewer === 'teacher' ? 'My students' : 'Students';
    const [search, setSearch] = useState(filters.search);

    // One query drives all three lists; each keeps its own page number, and
    // paging one card leaves the others where they were.
    const goTo = (params: Record<string, number | string | undefined>) =>
        router.get(
            window.location.pathname,
            {
                ...(filters.search ? { search: filters.search } : {}),
                ...(terms_pagination.current_page > 1 ? { terms_page: terms_pagination.current_page } : {}),
                ...(evaluations_pagination.current_page > 1 ? { page: evaluations_pagination.current_page } : {}),
                ...(assessments_pagination.current_page > 1
                    ? { assessments_page: assessments_pagination.current_page }
                    : {}),
                ...params,
            },
            { preserveState: true, preserveScroll: true },
        );

    const totalAttempts = summary.evaluations_taken + summary.assessments_taken;

    const content = (
        <>
            <nav aria-label="Breadcrumb" className="mb-3 -mt-2 text-sm text-muted">
                <Link href={backHref} className="hover:text-primary-dark">
                    {backLabel}
                </Link>{' '}
                / <span className="font-semibold text-ink">{student.name}</span>
            </nav>

            <div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-line bg-white p-5 shadow-card">
                <div className="flex min-w-0 flex-1 items-center gap-4">
                    <Avatar avatar={student.avatar} name={student.name} size="lg" />
                    <div className="min-w-0 flex-1">
                        <h2 className="truncate text-xl font-bold text-ink">{student.name}</h2>
                        <p className="truncate text-sm text-muted">
                            @{student.username}
                            {student.grade_level || student.section
                                ? ` · ${[student.grade_level, student.section].filter(Boolean).join(' ')}`
                                : ''}
                        </p>
                    </div>
                    <Badge tone="gray">Student</Badge>
                </div>
                <SearchBar
                    value={search}
                    onChange={setSearch}
                    onSearch={(value) =>
                        goTo({ search: value || undefined, page: undefined, terms_page: undefined, assessments_page: undefined })
                    }
                    placeholder="Search terms or submissions…"
                    className="w-full sm:w-72"
                />
            </div>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <StatCard
                    icon={Target}
                    value={`${summary.completed_topics}/${summary.topics_total}`}
                    label="Topics done"
                    hint={`${summary.topics_total > 0 ? Math.round((summary.completed_topics / summary.topics_total) * 100) : 0}% of the course`}
                />
                <StatCard
                    icon={CheckCircle}
                    value={summary.evaluations_taken}
                    label="Evaluations"
                    tone="neutral"
                    hint="Taken"
                />
                <StatCard
                    icon={ClipboardText}
                    value={summary.assessments_taken}
                    label="Assessments"
                    tone="neutral"
                    hint="Taken"
                />
                <StatCard
                    icon={UsersThree}
                    value={summary.average_score !== null ? `${summary.average_score}%` : '—'}
                    label="Average score"
                    tone="accent"
                    hint="All attempts"
                />
            </div>

            <div className="grid gap-6 lg:grid-cols-5">
                {/* Progress by term */}
                <section aria-labelledby="terms-heading" className="lg:col-span-3">
                    <Card className="h-full">
                        <CardTitle id="terms-heading">Progress by term</CardTitle>
                        {terms.length === 0 ? (
                            <EmptyState
                                icon={Books}
                                title={filters.search ? 'No terms match your search' : 'No published terms yet'}
                                description={filters.search ? 'Try a different keyword.' : "Published terms will show each student's progress here."}
                                className="mt-3 py-8"
                            />
                        ) : (
                            <div className="mt-4 space-y-6">
                                {terms.map((term) => (
                                    <div key={term.name}>
                                        <ProgressBar
                                            animated={term.percentage > 0}
                                            label={`${term.name} · ${term.completed}/${term.total} topics`}
                                            value={term.percentage}
                                        />
                                        <ul className="mt-2">
                                            {term.topics.map((topic) => (
                                                <li
                                                    key={topic.title}
                                                    className="flex items-center justify-between gap-3 border-b border-line py-2 last:border-0"
                                                >
                                                    <span className="min-w-0 flex-1 truncate text-sm text-ink">
                                                        {topic.title}
                                                    </span>
                                                    <span className="hidden shrink-0 text-xs text-muted sm:block">
                                                        {topic.attempts > 0
                                                            ? `${pluralize(topic.attempts, 'try')} · best ${topic.best_score}%`
                                                            : topic.started
                                                              ? 'Started'
                                                              : 'Not started'}
                                                    </span>
                                                    <Badge
                                                        tone={
                                                            topic.completed
                                                                ? 'green'
                                                                : topic.started
                                                                  ? 'yellow'
                                                                  : 'gray'
                                                        }
                                                    >
                                                        {topic.completed
                                                            ? 'Done'
                                                            : topic.started
                                                              ? 'In progress'
                                                              : 'Untouched'}
                                                    </Badge>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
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
                </section>

                {/* Submissions to check */}
                <section aria-labelledby="checking-heading" className="lg:col-span-2">
                    <Card className="h-full">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle id="checking-heading">Submissions</CardTitle>
                            {totalAttempts > 0 && (
                                <span className="text-sm font-semibold text-primary-dark">
                                    {pluralize(totalAttempts, 'to check')}
                                </span>
                            )}
                        </div>

                        {totalAttempts === 0 ||
                        (evaluations_pagination.total === 0 && assessments_pagination.total === 0) ? (
                            <EmptyState
                                icon={Eye}
                                title={filters.search ? 'No submissions match your search' : 'Nothing to check yet'}
                                description={
                                    filters.search
                                        ? 'Try a different keyword.'
                                        : 'When this student submits an evaluation or assessment, their answers appear here.'
                                }
                                className="mt-3 py-8"
                            />
                        ) : (
                            <div className="mt-4 space-y-5">
                                {[
                                    {
                                        label: 'Evaluations',
                                        rows: evaluationAttempts,
                                        pagination: evaluations_pagination,
                                        param: 'page',
                                    },
                                    {
                                        label: 'Assessments',
                                        rows: assessmentAttempts,
                                        pagination: assessments_pagination,
                                        param: 'assessments_page',
                                    },
                                ].map((group) =>
                                    group.rows.length === 0 && group.pagination.total === 0 ? null : (
                                        <div key={group.label}>
                                            <p className="mb-2 text-xs font-bold uppercase tracking-wide text-muted">
                                                {group.label}
                                            </p>
                                            <ul className="space-y-2">
                                                {group.rows.map((attempt) => (
                                                    <li key={`${group.label}-${attempt.id}`}>
                                                        <Link
                                                            href={attempt.url}
                                                            className="group flex items-center gap-3 rounded-2xl border border-line px-3 py-2.5 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card"
                                                        >
                                                            <span className="min-w-0 flex-1">
                                                                <span className="block truncate text-sm font-semibold text-ink">
                                                                    {attempt.title}
                                                                </span>
                                                                <span className="block truncate text-xs text-muted">
                                                                    {attempt.submitted_at
                                                                        ? `${formatDate(attempt.submitted_at)} · ${relativeTime(attempt.submitted_at)}`
                                                                        : 'No date'}
                                                                </span>
                                                            </span>
                                                            <span
                                                                className={cn(
                                                                    'shrink-0 text-sm font-bold',
                                                                    attempt.passed ? 'text-primary-dark' : 'text-muted',
                                                                )}
                                                            >
                                                                {attempt.percentage}%
                                                            </span>
                                                            <Badge tone={attempt.passed ? 'green' : 'yellow'}>
                                                                {attempt.passed ? 'Pass' : 'Review'}
                                                            </Badge>
                                                            <span className="hidden shrink-0 items-center gap-1 text-xs font-bold text-primary-dark group-hover:flex">
                                                                Check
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
                                            <Pagination
                                                current={group.pagination.current_page}
                                                last={group.pagination.last_page}
                                                total={group.pagination.total}
                                                noun={group.label.toLowerCase()}
                                                onPage={(page) => goTo({ [group.param]: page })}
                                            />
                                        </div>
                                    ),
                                )}
                            </div>
                        )}
                    </Card>
                </section>
            </div>
        </>
    );

    if (viewer === 'teacher') {
        return <TeacherLayout>{content}</TeacherLayout>;
    }

    return <AdminLayout title="Student progress">{content}</AdminLayout>;
}
