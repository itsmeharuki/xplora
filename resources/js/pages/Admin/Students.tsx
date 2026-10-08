import { ArrowRight, CaretRight, ClipboardText, Target, UsersThree } from '@phosphor-icons/react';
import { Link } from '@inertiajs/react';
import Avatar from '@/components/ui/Avatar';
import Card from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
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

export default function Students({ students, topics_total }: { students: StudentRow[]; topics_total: number }) {
    const withActivity = students.filter((row) => row.completed_topics > 0 || row.evaluations_taken > 0);
    const classAverage =
        students.length > 0
            ? Math.round(
                  students.reduce((sum, row) => sum + (row.evaluations_average ?? row.assessments_average ?? 0), 0) /
                      students.length,
              )
            : 0;

    return (
        <AdminLayout title="Student progress">
            <p className="-mt-2 mb-6 max-w-2xl text-sm leading-relaxed text-muted">
                A read-only overview across {pluralize(topics_total, 'published topic')}.{' '}
                {withActivity.length > 0
                    ? `${pluralize(withActivity.length, 'student')} has started learning.`
                    : 'No student has started yet.'}
            </p>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                <StatCard icon={UsersThree} value={students.length} label="Students" hint="Enrolled accounts" />
                <StatCard
                    icon={Target}
                    value={classAverage > 0 ? `${classAverage}%` : '—'}
                    label="Class average"
                    tone="accent"
                    hint="Across all attempts"
                />
                <StatCard
                    icon={ClipboardText}
                    value={students.reduce((sum, row) => sum + row.evaluations_taken + row.assessments_taken, 0)}
                    label="Attempts submitted"
                    tone="primary"
                    hint="Waiting to be checked"
                />
            </div>

            {students.length === 0 ? (
                <EmptyState
                    icon={UsersThree}
                    title="No students yet"
                    description="Student accounts appear here as soon as they register."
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
                                                {student.evaluations_average ?? student.assessments_average ?? '—'}%
                                            </span>
                                            <span className="block text-[11px] text-muted">Average</span>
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
                                            weight="bold"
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
                <p className="mt-4 flex items-center gap-2 text-xs text-muted">
                    <ArrowRight size={14} aria-hidden="true" />
                    Open a student to check their submitted answers.
                </p>
            )}
        </AdminLayout>
    );
}
