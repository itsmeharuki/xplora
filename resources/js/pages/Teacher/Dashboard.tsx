import {
    CalendarBlank,
    CaretRight,
    ChartBar,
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
import TeacherLayout from '@/layouts/TeacherLayout';
import { cn, pluralize, relativeTime } from '@/lib/utils';

interface SectionRow {
    id: number;
    grade_level: string;
    name: string;
    students: number;
}

interface StudentRow {
    id: number;
    name: string;
    username: string;
    avatar: string | null;
    id_number: string | null;
    grade_level: string | null;
    section: string | null;
    completed_topics: number;
    topics_total: number;
    percentage: number;
    evaluations_taken: number;
    evaluations_average: number | null;
    assessments_taken: number;
    assessments_average: number | null;
    last_active_at: string | null;
}

interface PendingRow {
    id: number;
    kind: 'evaluation' | 'assessment';
    title: string;
    student: string;
    percentage: number;
    passed: boolean;
    submitted_at: string | null;
    url: string;
}

export default function Dashboard({
    sections,
    students,
    pending,
    filters,
    pagination,
    pending_pagination,
    summary,
}: {
    sections: SectionRow[];
    students: StudentRow[];
    pending: PendingRow[];
    filters: { search?: string; pending_search?: string };
    pagination: { current_page: number; last_page: number; total: number };
    pending_pagination: { current_page: number; last_page: number; total: number };
    summary: {
        sections: number;
        students: number;
        to_check: number;
        class_average: number | null;
    };
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [pendingSearch, setPendingSearch] = useState(filters.pending_search ?? '');

    // Each list keeps its own query and page number; changing one filter
    // preserves the other so the two cards never fight over the URL.
    const onSearch = (value: string) => {
        setSearch(value);
        router.get(
            '/teacher',
            {
                ...(value ? { search: value } : {}),
                ...(filters.pending_search ? { pending_search: filters.pending_search } : {}),
                ...(pending_pagination.current_page > 1
                    ? { pending_page: pending_pagination.current_page }
                    : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const goToPage = (page: number) => {
        router.get(
            '/teacher',
            {
                ...(filters.search ? { search: filters.search } : {}),
                ...(filters.pending_search ? { pending_search: filters.pending_search } : {}),
                ...(pending_pagination.current_page > 1
                    ? { pending_page: pending_pagination.current_page }
                    : {}),
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const onPendingSearch = (value: string) => {
        setPendingSearch(value);
        router.get(
            '/teacher',
            {
                ...(value ? { pending_search: value } : {}),
                ...(filters.search ? { search: filters.search } : {}),
                ...(pagination.current_page > 1 ? { page: pagination.current_page } : {}),
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const goToPendingPage = (page: number) => {
        router.get(
            '/teacher',
            {
                ...(filters.pending_search ? { pending_search: filters.pending_search } : {}),
                ...(filters.search ? { search: filters.search } : {}),
                ...(pagination.current_page > 1 ? { page: pagination.current_page } : {}),
                pending_page: page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <TeacherLayout>
            <div className="space-y-6">
                <header>
                    <p className="text-sm font-semibold text-primary-dark">Your classes</p>
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">My students</h1>
                    <p className="mt-1 text-sm leading-relaxed text-muted">
                        {sections.length === 0
                            ? 'No sections have been assigned to you yet — ask your administrator.'
                            : `You handle ${pluralize(summary.students, 'student')} across ${pluralize(
                                  summary.sections,
                                  'section',
                              )}.`}
                    </p>
                </header>

                <section aria-label="Class at a glance">
                    <div className="stagger-enter grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                        <StatCard
                            icon={CalendarBlank}
                            value={summary.sections}
                            label="Sections"
                            tone="neutral"
                            hint="Assigned to you"
                        />
                        <StatCard
                            icon={UsersThree}
                            value={summary.students}
                            label="Students"
                            tone="primary"
                            hint="In your sections"
                        />
                        <StatCard
                            icon={Eye}
                            value={summary.to_check}
                            label="To check"
                            tone={summary.to_check > 0 ? 'accent' : 'neutral'}
                            hint={summary.to_check > 0 ? 'Submissions waiting' : 'All checked'}
                        />
                        <StatCard
                            icon={Target}
                            value={summary.class_average !== null ? `${summary.class_average}%` : '—'}
                            label="Class average"
                            tone="primary"
                            hint="Across your students"
                        />
                    </div>
                </section>

                {sections.length > 0 && (
                    <section aria-labelledby="sections-heading">
                        <Card>
                            <CardTitle id="sections-heading">Sections you handle</CardTitle>
                            <ul className="mt-4 flex flex-wrap gap-2">
                                {sections.map((section) => (
                                    <li key={section.id}>
                                        <span className="inline-flex items-center gap-2 rounded-full border border-line bg-canvas px-3 py-1.5 text-sm font-semibold text-ink">
                                            <span className="text-muted">{section.grade_level}</span>
                                            {section.name}
                                            <span className="rounded-full bg-primary-light px-2 py-0.5 text-xs font-bold text-primary-dark">
                                                {section.students}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </section>
                )}

                <div className="stagger-enter grid gap-6 lg:grid-cols-5">
                    {/* Students */}
                    {/* min-w-0: grid items default to a content-based minimum — a
                        long display name would otherwise widen the whole column. */}
                    <section aria-labelledby="students-heading" className="min-w-0 lg:col-span-3">
                        <Card className="h-full">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle id="students-heading">Students</CardTitle>
                                <span className="text-sm font-semibold text-primary-dark">
                                    Only your sections
                                </span>
                            </div>

                            <SearchBar
                                className="mt-4"
                                value={search}
                                onChange={setSearch}
                                onSearch={onSearch}
                                placeholder="Search students…"
                            />

                            {students.length === 0 ? (
                                <EmptyState
                                    icon={UsersThree}
                                    title={
                                        filters.search ? 'No students match your search' : 'No students here yet'
                                    }
                                    description={
                                        filters.search
                                            ? 'Try a different name, username or section.'
                                            : 'Students appear once they register into one of your sections.'
                                    }
                                    className="mt-3 py-8"
                                />
                            ) : (
                                <>
                                    <ul className="mt-4 space-y-2">
                                    {students.map((student) => (
                                        <li key={student.id}>
                                            <Link
                                                href={`/admin/students/${student.id}`}
                                                className="group flex flex-col gap-3 rounded-2xl border border-line px-4 py-3 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card sm:flex-row sm:items-center sm:gap-4"
                                            >
                                                <span className="flex min-w-0 items-center gap-3 sm:w-64">
                                                    <Avatar
                                                        avatar={student.avatar}
                                                        name={student.name}
                                                        size="md"
                                                    />
                                                    <span className="min-w-0">
                                                        <span className="block truncate text-sm font-bold text-ink">
                                                            {student.name}
                                                        </span>
                                                        <span className="block truncate text-xs text-muted">
                                                            {student.id_number
                                                                ? `ID ${student.id_number} · `
                                                                : ''}
                                                            {student.grade_level ?? '—'} {student.section ?? ''}
                                                        </span>
                                                    </span>
                                                </span>

                                                <span className="min-w-0 flex-1">
                                                    <ProgressBar
                                                        animated={student.percentage > 0}
                                                        label={`${student.completed_topics}/${student.topics_total} topics`}
                                                        value={student.percentage}
                                                    />
                                                </span>

                                                <span className="flex shrink-0 items-center gap-4 text-right">
                                                    <span className="text-center">
                                                        <span className="block text-sm font-bold text-ink">
                                                            {student.evaluations_taken +
                                                                student.assessments_taken}
                                                        </span>
                                                        <span className="block text-[11px] text-muted">
                                                            Attempts
                                                        </span>
                                                    </span>
                                                    <span className="text-center">
                                                        <span
                                                            className={cn(
                                                                'block text-sm font-bold',
                                                                (student.evaluations_average ??
                                                                    student.assessments_average) !== null
                                                                    ? 'text-primary-dark'
                                                                    : 'text-muted',
                                                            )}
                                                        >
                                                            {student.evaluations_average ??
                                                                student.assessments_average ??
                                                                '—'}
                                                            %
                                                        </span>
                                                        <span className="block text-[11px] text-muted">
                                                            Average
                                                        </span>
                                                    </span>
                                                    <CaretRight
                                                        size={16}
                                                        weight="duotone"
                                                        aria-hidden="true"
                                                        className="hidden text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark sm:block"
                                                    />
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                    </ul>
                                    <Pagination
                                        current={pagination.current_page}
                                        last={pagination.last_page}
                                        total={pagination.total}
                                        noun="students"
                                        onPage={goToPage}
                                    />
                                </>
                            )}
                        </Card>
                    </section>

                    {/* Submissions to check */}
                    <section aria-labelledby="checking-heading" className="min-w-0 lg:col-span-2">
                        <Card className="h-full">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle id="checking-heading">To check</CardTitle>
                                {summary.to_check > 0 && (
                                    <span className="text-sm font-semibold text-primary-dark">
                                        {pluralize(summary.to_check, 'submission')}
                                    </span>
                                )}
                            </div>

                            <SearchBar
                                value={pendingSearch}
                                onChange={setPendingSearch}
                                onSearch={onPendingSearch}
                                placeholder="Search submissions…"
                                className="mt-3"
                            />

                            {pending.length === 0 ? (
                                <EmptyState
                                    icon={ClipboardText}
                                    title={filters.pending_search ? 'No submissions match your search' : 'Nothing waiting'}
                                    description={
                                        filters.pending_search
                                            ? 'Try a different keyword.'
                                            : 'Evaluation and assessment submissions from your students show up here.'
                                    }
                                    className="mt-3 py-8"
                                />
                            ) : (
                                <ul className="mt-4 space-y-2">
                                    {pending.map((row) => (
                                        <li key={`${row.kind}-${row.id}`}>
                                            <Link
                                                href={row.url}
                                                className="group flex items-center gap-3 rounded-2xl border border-line px-3 py-2.5 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card"
                                            >
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm font-semibold text-ink">
                                                        {row.student}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted">
                                                        {row.title} ·{' '}
                                                        {row.submitted_at
                                                            ? relativeTime(row.submitted_at)
                                                            : 'no date'}
                                                    </span>
                                                </span>
                                                <span
                                                    className={cn(
                                                        'shrink-0 text-sm font-bold',
                                                        row.passed ? 'text-primary-dark' : 'text-muted',
                                                    )}
                                                >
                                                    {row.percentage}%
                                                </span>
                                                <Badge tone={row.passed ? 'green' : 'yellow'}>
                                                    {row.passed ? 'Pass' : 'Review'}
                                                </Badge>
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
                            <Pagination
                                current={pending_pagination.current_page}
                                last={pending_pagination.last_page}
                                total={pending_pagination.total}
                                noun="submissions"
                                onPage={goToPendingPage}
                            />
                        </Card>
                    </section>
                </div>

                <p className="flex items-center gap-2 text-xs text-muted">
                    <ChartBar size={14} aria-hidden="true" />
                    You only see students registered into the sections assigned to you.
                </p>
            </div>
        </TeacherLayout>
    );
}
