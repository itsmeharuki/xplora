import {
    ArrowRight,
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
import DashboardGuide from '@/components/DashboardGuide';
import TeacherFinalExams, { type FinalExamRow } from '@/components/TeacherFinalExams';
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
    terms: { id: number; name: string; unlocked: boolean }[];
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
    term_grades: { term_id: number; term: string; quiz_average: number | null; exam_score: number | null; grade: number | null; quiz_weight: number; exam_weight: number }[];
    last_active_at: string | null;
}

interface PendingRow {
    section: string | null;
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
    section_options,
    sections_pagination,
    final_exams,
}: {
    sections: SectionRow[];
    final_exams: FinalExamRow[];
    students: StudentRow[];
    pending: PendingRow[];
    filters: { search?: string; pending_search?: string; section?: number | null };
    section_options: { id: number; name: string; grade_level: string }[];
    sections_pagination: { current_page: number; last_page: number; total: number };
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
    const [savingTerm, setSavingTerm] = useState<string | null>(null);
    const sectionQuery = {
        ...(filters.section ? { section: filters.section } : {}),
        ...(sections_pagination.current_page > 1 ? { sections_page: sections_pagination.current_page } : {}),
    };
    const changeSection = (section: string) => router.get('/teacher', {
        ...sectionQuery, section: section || undefined,
        search: filters.search, pending_search: filters.pending_search,
    }, { preserveState: true, preserveScroll: true });
    const goToSectionPage = (page: number) => router.get('/teacher', {
        ...sectionQuery, sections_page: page, search: filters.search,
        pending_search: filters.pending_search, page: pagination.current_page,
        pending_page: pending_pagination.current_page,
    }, { preserveState: true, preserveScroll: true });
    const toggleTerm = (section: SectionRow, term: SectionRow['terms'][number]) => {
        setSavingTerm(`${section.id}-${term.id}`);
        router.patch(`/teacher/sections/${section.id}/terms/${term.id}`, { unlocked: !term.unlocked }, {
            preserveScroll: true, onFinish: () => setSavingTerm(null),
        });
    };

    // Each list keeps its own query and page number; changing one filter
    // preserves the other so the two cards never fight over the URL.
    const onSearch = (value: string) => {
        setSearch(value);
        router.get(
            '/teacher',
            {
                ...sectionQuery,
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
                ...sectionQuery,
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
                ...sectionQuery,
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
                ...sectionQuery,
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
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">Teacher dashboard</h1>
                    <p className="mt-1 text-sm leading-relaxed text-muted">
                        {summary.sections === 0
                            ? 'No sections have been assigned to you yet — ask your administrator.'
                            : `You handle ${pluralize(summary.students, 'student')} across ${pluralize(
                                  summary.sections,
                                  'section',
                              )}.`}
                    </p>
                </header>

                <section aria-labelledby="teacher-next-heading" className="study-banner rounded-3xl p-5 sm:p-6">
                    <p className="text-xs font-semibold uppercase tracking-wide text-white/75">Start here</p>
                    <h2 id="teacher-next-heading" className="mt-2 text-xl font-bold sm:text-2xl">
                        {sections.length === 0 ? 'Your classes need to be assigned' : summary.to_check > 0 ? 'Review your students’ work' : 'Get to know your class progress'}
                    </h2>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-white/90">
                        {sections.length === 0
                            ? 'Ask your system administrator to open Users, find your teacher account, and assign your sections. Your students will appear here after that.'
                            : summary.to_check > 0
                              ? `${pluralize(summary.to_check, 'submission')} available. Scores are calculated automatically. Open a submission to see the answers and feedback.`
                              : 'Open a student to see their completed topics and scores. Submitted quizzes and term tests will appear here as your class starts learning.'}
                    </p>
                    {sections.length > 0 && (
                        <div className="mt-4 flex flex-wrap gap-3">
                            <a href={summary.to_check > 0 ? '#submissions-section' : '#students-section'} className="action-control bg-white text-primary-dark hover:bg-primary-light focus-visible:outline-white">
                                {summary.to_check > 0 ? 'View student submissions' : 'View my students'}
                                <ArrowRight size={18} aria-hidden="true" />
                            </a>
                            <a href={summary.to_check > 0 ? '#students-section' : '#submissions-section'} className="action-control border border-white/40 text-white hover:bg-white/10 focus-visible:outline-white">
                                {summary.to_check > 0 ? 'View my students' : 'View submissions'}
                            </a>
                        </div>
                    )}
                </section>

                <DashboardGuide title="New here? How to use your teacher dashboard" defaultOpen={sections.length === 0} steps={[
                    { title: 'Check your assigned classes', description: 'Only students in your assigned sections appear here. Contact your administrator if a section is missing.' },
                    { title: 'Open a student', description: 'Search by name, username or section, then choose View progress to see their learning record.', href: '#students-section', action: 'Find a student' },
                    { title: 'Review submitted answers', description: 'Open a quiz or term test to see its automatic score and answer feedback. Submissions remain available after you open them.', href: '#submissions-section', action: 'View submissions' },
                ]} />

                <section aria-label="Class at a glance">
                    <div className="stagger-enter grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                        <StatCard
                            icon={CalendarBlank}
                            value={summary.sections}
                            label="Sections"
                            tone="neutral"
                            hint="Assigned to you"
                            href={sections.length > 0 ? '#sections-section' : undefined}
                        />
                        <StatCard
                            icon={UsersThree}
                            value={summary.students}
                            label="Students"
                            tone="primary"
                            hint="In your sections"
                            href="#students-section"
                        />
                        <StatCard
                            icon={Eye}
                            value={summary.to_check}
                            label="Submissions"
                            tone={summary.to_check > 0 ? 'accent' : 'neutral'}
                            hint={summary.to_check > 0 ? 'Open to review answers' : 'None submitted yet'}
                            href="#submissions-section"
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

                {summary.sections > 0 && (
                    <section id="sections-section" tabIndex={-1} aria-labelledby="sections-heading" className="scroll-mt-36">
                        <Card>
                            <CardTitle id="sections-heading">Sections you handle</CardTitle>
                            <p className="mt-2 text-sm text-muted">Terms start locked for students. Unlock each term when this section is ready.</p>
                            <ul className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {sections.map((section) => (
                                    <li key={section.id} className="min-w-0 rounded-2xl border border-line bg-canvas p-4">
                                        <button type="button" aria-pressed={filters.section === section.id} onClick={() => changeSection(String(section.id))} className={cn('flex min-h-11 w-full flex-wrap items-center gap-2 rounded-xl p-2 text-left text-sm font-semibold hover:text-primary-dark', filters.section === section.id ? 'bg-primary-light text-primary-dark' : 'text-ink')}>
                                            <span className="min-w-0 break-words text-muted">{section.grade_level}</span>
                                            <span className="min-w-0 break-words">{section.name}</span>
                                            <span className="rounded-full bg-primary-light px-2 py-0.5 text-xs font-bold text-primary-dark">
                                                {section.students}
                                            </span>
                                        </button>
                                        <p className="mt-1 text-xs text-muted">{filters.section === section.id ? 'Showing this section' : 'Select to view students and submissions'}</p>
                                        <ul className="mt-3 space-y-2">
                                            {section.terms.map((term) => (
                                                <li key={term.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
                                                    <span className="min-w-0 break-words text-sm font-semibold text-ink">{term.name}</span>
                                                    <button type="button" disabled={savingTerm !== null} aria-label={`${term.unlocked ? 'Lock' : 'Unlock'} ${term.name} for ${section.name}`} onClick={() => toggleTerm(section, term)} className="action-control border border-line bg-white text-primary-dark hover:bg-primary-light disabled:opacity-50">
                                                        {savingTerm === `${section.id}-${term.id}` ? 'Saving…' : term.unlocked ? 'Unlocked · Lock' : 'Locked · Unlock'}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                        {section.terms.length === 0 && <p className="mt-3 text-xs text-muted">No published terms yet.</p>}
                                    </li>
                                ))}
                            </ul>
                            <Pagination current={sections_pagination.current_page} last={sections_pagination.last_page} total={sections_pagination.total} noun="sections" onPage={goToSectionPage} />
                        </Card>
                    </section>
                )}

                {summary.sections > 0 && (
                    <div>
                        <label htmlFor="teacher-section" className="text-sm font-semibold text-ink">Filter students and submissions by section</label>
                        <select id="teacher-section" value={filters.section ?? ''} onChange={(event) => changeSection(event.target.value)} className="mt-2 block min-h-11 w-full rounded-xl border border-line bg-white px-3 text-sm text-ink sm:max-w-sm">
                            <option value="">All assigned sections</option>
                            {section_options.map((section) => <option key={section.id} value={section.id}>{section.grade_level} · {section.name}</option>)}
                        </select>
                    </div>
                )}
                <TeacherFinalExams rows={final_exams} />
                <div className="stagger-enter grid gap-6 lg:grid-cols-5">
                    {/* Students */}
                    {/* min-w-0: grid items default to a content-based minimum — a
                        long display name would otherwise widen the whole column. */}
                    <section id="students-section" tabIndex={-1} aria-labelledby="students-heading" className="min-w-0 scroll-mt-36 lg:col-span-3">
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
                                label="Find a student"
                                onChange={setSearch}
                                onSearch={onSearch}
                                placeholder="Name, username or section…"
                            />
                            <p className="mt-2 text-xs leading-relaxed text-muted">Open a student to view completed topics, quiz scores and submitted answers.</p>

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
                                    {students.map((student, index) => (
                                        <li key={student.id}>
                                            {(index === 0 || students[index - 1].section !== student.section) && <h3 className="pb-2 pt-3 text-sm font-bold text-primary-dark">{student.grade_level} · {student.section}</h3>}
                                            <Link
                                                href={`/admin/students/${student.id}`}
                                                className="group flex flex-col gap-3 rounded-2xl border border-line px-4 py-3 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card"
                                            >
                                                <span className="flex min-w-0 items-center gap-3">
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

                                                <span className="flex flex-wrap items-center gap-4 text-right">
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
                                                            {student.evaluations_average !== null
                                                                ? `${student.evaluations_average}%`
                                                                : student.assessments_average !== null
                                                                  ? `${student.assessments_average}%`
                                                                  : '—'}
                                                        </span>
                                                        <span className="block text-[11px] text-muted">
                                                            {student.evaluations_average !== null ? 'Quiz average' : student.assessments_average !== null ? 'Term test avg.' : 'No scores yet'}
                                                        </span>
                                                    </span>
                                                    <span className="ml-auto text-xs font-semibold text-primary-dark">View progress</span>
                                                    <CaretRight
                                                        size={16}
                                                        weight="duotone"
                                                        aria-hidden="true"
                                                        className="hidden text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark sm:block"
                                                    />
                                                </span>
                                            </Link>
                                            <div className="mt-3 grid gap-2 border-t border-line pt-3 sm:grid-cols-2">
                                                {student.term_grades.map((grade) => <div key={grade.term_id} className="rounded-xl bg-canvas p-3 text-xs">
                                                    <p className="font-bold text-ink">{grade.term} · {grade.grade === null ? 'Grade pending' : `Grade: ${grade.grade}%`}</p>
                                                    <p className="mt-1 text-muted">Quizzes: {grade.quiz_average === null ? 'Pending' : `${grade.quiz_average}%`} · Final exam: {grade.exam_score === null ? 'Pending' : `${grade.exam_score}%`}</p>
                                                    <p className="mt-1 text-muted">{grade.quiz_weight}% quizzes + {grade.exam_weight}% exam · latest submitted attempts</p>
                                                </div>)}
                                            </div>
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

                    {/* Submitted work stays available for review. */}
                    <section id="submissions-section" tabIndex={-1} aria-labelledby="checking-heading" className="min-w-0 scroll-mt-36 lg:col-span-2">
                        <Card className="h-full">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <CardTitle id="checking-heading">Student submissions</CardTitle>
                                {summary.to_check > 0 && (
                                    <span className="text-sm font-semibold text-primary-dark">
                                        {pluralize(summary.to_check, 'submission')}
                                    </span>
                                )}
                            </div>
                            <p className="mt-2 text-xs leading-relaxed text-muted">Automatically scored quizzes and term tests. Open one to review answers; it stays in this list afterward.</p>

                            <SearchBar
                                value={pendingSearch}
                                label="Find a submission"
                                onChange={setPendingSearch}
                                onSearch={onPendingSearch}
                                placeholder="Search submissions…"
                                className="mt-3"
                            />

                            {pending.length === 0 ? (
                                <EmptyState
                                    icon={ClipboardText}
                                    title={filters.pending_search ? 'No submissions match your search' : 'No submissions yet'}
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
                                                className="group flex flex-col gap-3 rounded-2xl border border-line px-3 py-3 transition hover:-translate-y-0.5 hover:border-primary hover:bg-canvas hover:shadow-card"
                                            >
                                                <span className="min-w-0 flex-1">
                                                    <span className="block break-words text-sm font-semibold text-ink">
                                                        {row.student}
                                                    </span>
                                                    <span className="mt-1 block break-words text-xs leading-relaxed text-muted">
                                                        {row.title} ·{' '}
                                                        {row.submitted_at
                                                            ? relativeTime(row.submitted_at)
                                                            : 'no date'}
                                                    </span>
                                                    <span className="mt-1 block text-xs text-muted">{row.section} · {row.kind === 'evaluation' ? 'Topic quiz' : 'Term assessment'}</span>
                                                </span>
                                                <span className="flex flex-wrap items-center gap-2">
                                                    <span
                                                        className={cn(
                                                            'shrink-0 text-sm font-bold',
                                                            row.passed ? 'text-primary-dark' : 'text-muted',
                                                        )}
                                                    >
                                                        {row.percentage}%
                                                    </span>
                                                    <Badge tone={row.passed ? 'green' : 'yellow'}>
                                                        {row.passed ? 'Passed' : 'Below passing score'}
                                                    </Badge>
                                                    <span className="ml-auto text-xs font-semibold text-primary-dark">View answers</span>
                                                    <CaretRight
                                                        size={16}
                                                        weight="duotone"
                                                        aria-hidden="true"
                                                        className="shrink-0 text-muted transition-transform duration-300 group-hover:translate-x-0.5 group-hover:text-primary-dark"
                                                    />
                                                </span>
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
