import { ArrowRight, CaretRight, ClipboardText, Target, UsersThree } from '@phosphor-icons/react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Avatar from '@/components/ui/Avatar';
import Card from '@/components/ui/Card';
import Pagination from '@/components/ui/Pagination';
import ProgressBar from '@/components/ui/ProgressBar';
import SearchBar from '@/components/ui/SearchBar';
import StatCard from '@/components/ui/StatCard';
import { EmptyState } from '@/components/ui/States';
import AdminLayout from '@/layouts/AdminLayout';
import { cn, pluralize, relativeTime } from '@/lib/utils';

interface StudentRow {
    id: number;
    name: string;
    username: string;
    avatar: string | null;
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

export default function Students({
    students,
    topics_total,
    summary,
    filters,
    pagination,
}: {
    students: StudentRow[];
    topics_total: number;
    summary: {
        students: number;
        with_activity: number;
        attempts: number;
        class_average: number | null;
    };
    filters: { search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    const onSearch = (value: string) => {
        setSearch(value);
        router.get('/admin/students', value ? { search: value } : {}, { preserveState: true, preserveScroll: true });
    };

    const goToPage = (page: number) => {
        router.get(
            '/admin/students',
            {
                ...(filters.search ? { search: filters.search } : {}),
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Student progress">
            <p className="-mt-2 mb-6 max-w-2xl text-sm leading-relaxed text-muted">
                A read-only overview across {pluralize(topics_total, 'published topic')}.{' '}
                {summary.with_activity > 0
                    ? `${pluralize(summary.with_activity, 'student')} has started learning.`
                    : 'No student has started yet.'}
            </p>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                <StatCard icon={UsersThree} value={summary.students} label="Students" hint="Match this filter" />
                <StatCard
                    icon={Target}
                    value={summary.class_average !== null ? `${summary.class_average}%` : '—'}
                    label="Class average"
                    tone="accent"
                    hint="Across all attempts"
                />
                <StatCard
                    icon={ClipboardText}
                    value={summary.attempts}
                    label="Attempts submitted"
                    tone="primary"
                    hint="Automatically scored submissions"
                />
            </div>

            <SearchBar
                className="mb-4 max-w-md"
                value={search}
                onChange={setSearch}
                onSearch={onSearch}
                placeholder="Search name, username or section…"
            />

            {students.length === 0 ? (
                <EmptyState
                    icon={UsersThree}
                    title={filters.search ? 'No students match your search' : 'No students yet'}
                    description={
                        filters.search
                            ? 'Try a different name, username or section.'
                            : 'Student accounts appear here as soon as they register.'
                    }
                />
            ) : (
                <Card padded={false}>
                    <ul className="divide-y divide-line">
                        {students.map((student) => (
                            <li key={student.id}>
                                <Link
                                    href={`/admin/students/${student.id}`}
                                    className="group flex flex-col gap-3 px-4 py-4 transition hover:bg-canvas sm:flex-row sm:items-center sm:gap-5 sm:px-6"
                                >
                                    <span className="flex min-w-0 items-center gap-3 sm:w-72">
                                        <Avatar avatar={student.avatar} name={student.name} size="md" />
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-bold text-ink">
                                                {student.name}
                                            </span>
                                            <span className="block truncate text-xs text-muted">
                                                @{student.username}
                                                {student.grade_level || student.section
                                                    ? ` · ${[student.grade_level, student.section].filter(Boolean).join(' ')}`
                                                    : ''}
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

                                    <span className="flex shrink-0 items-center gap-5 text-right">
                                        <span className="text-center">
                                            <span className="block text-sm font-bold text-ink">
                                                {student.evaluations_taken + student.assessments_taken}
                                            </span>
                                            <span className="block text-[11px] text-muted">Attempts</span>
                                        </span>
                                        <span className="text-center">
                                            <span
                                                className={cn(
                                                    'block text-sm font-bold',
                                                    (student.evaluations_average ?? student.assessments_average) !== null
                                                        ? 'text-primary-dark'
                                                        : 'text-muted',
                                                )}
                                            >
                                                {student.evaluations_average !== null
                                                    ? `${student.evaluations_average}%`
                                                    : student.assessments_average !== null
                                                      ? `${student.assessments_average}%`
                                                      : '—'}
                                            </span>
                                            <span className="block text-[11px] text-muted">{student.evaluations_average !== null ? 'Quiz average' : student.assessments_average !== null ? 'Term test avg.' : 'No scores yet'}</span>
                                        </span>
                                        <span className="hidden text-right md:block">
                                            <span className="block text-xs font-semibold text-muted">
                                                {student.last_active_at ? relativeTime(student.last_active_at) : 'No activity'}
                                            </span>
                                            <span className="block text-[11px] text-muted">
                                                {student.completed_topics > 0
                                                    ? `${pluralize(student.completed_topics, 'topic')} done`
                                                    : 'Not started'}
                                            </span>
                                        </span>
                                        <CaretRight
                                            size={16}
                                            weight="duotone"
                                            aria-hidden="true"
                                            className="text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark"
                                        />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {students.length > 0 && (
                <>
                    <Pagination
                        current={pagination.current_page}
                        last={pagination.last_page}
                        total={pagination.total}
                        noun="students"
                        onPage={goToPage}
                    />
                    <p className="mt-4 flex items-center gap-2 text-xs text-muted">
                    <ArrowRight size={14} aria-hidden="true" />
                        Open a student to check their submitted answers.
                    </p>
                </>
            )}
        </AdminLayout>
    );
}
