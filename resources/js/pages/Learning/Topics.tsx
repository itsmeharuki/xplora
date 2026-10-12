import useContentGeneration from '@/lib/useContentGeneration';
import { CaretRight, Check } from '@phosphor-icons/react';
import { Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Button from '@/components/ui/Button';
import GenerationStatus from '@/components/GenerationStatus';
import Badge from '@/components/ui/Badge';
import Card from '@/components/ui/Card';
import Pagination from '@/components/ui/Pagination';
import ProgressBar from '@/components/ui/ProgressBar';
import SearchBar from '@/components/ui/SearchBar';
import { EmptyState } from '@/components/ui/States';
import StudentLayout from '@/layouts/StudentLayout';
import type { SharedProps } from '@/types';

interface TopicRow {
    id: number;
    title: string;
    slug: string;
    short_description: string | null;
    estimated_minutes: number;
    position: number;
    started: boolean;
    completed: boolean;
    best_score: number;
    passing_score: number | null;
    has_evaluation: boolean;
    has_activity: boolean;
}

export default function Topics({
    term,
    topics,
    summary,
    filters,
    pagination,
    assessment,
    section_completion,
    exam_needs_generation,
    term_grade,
}: {
    term: { id: number; name: string; slug: string; description: string | null };
    topics: TopicRow[];
    summary: { completed: number; total: number; percentage: number };
    filters: { search?: string };
    pagination: { current_page: number; last_page: number; total: number };
    section_completion: { completed: number; total: number; ready: boolean };
    exam_needs_generation: boolean;
    term_grade: { quiz_average: number | null; exam_score: number | null; grade: number | null; quiz_weight: number; exam_weight: number } | null;
    assessment: {
        lock_reason: string | null;
        id: number;
        title: string;
        question_count: number;
        last_result: { percentage: number; passed: boolean; submitted_at: string } | null;
    } | null;
}) {
    const canTake = usePage<SharedProps>().props.auth.user?.can_take_quizzes ?? true;
    const [search, setSearch] = useState(filters.search ?? '');
    const generation = useContentGeneration(`exam:${usePage<SharedProps>().props.auth.user?.id}:${term.id}`, () => {
        router.reload({ only: ['section_completion', 'assessment', 'exam_needs_generation', 'term_grade'] });
    });
    const generating = generation.busy;
    const requested = useRef(false);
    usePoll(15000, { only: ['section_completion', 'assessment', 'exam_needs_generation', 'term_grade'] });
    const prepareExam = () => { void generation.run(`/generation/terms/${term.id}/exam`); };
    useEffect(() => {
        if (canTake && section_completion.ready && exam_needs_generation && !requested.current) {
            requested.current = true;
            prepareExam();
        }
    }, [canTake, section_completion.ready, exam_needs_generation]);

    const onSearch = (value: string) => {
        setSearch(value);
        router.get(
            `/learn/${term.slug}`,
            value ? { search: value } : {},
            { preserveState: true, preserveScroll: true },
        );
    };

    const goToPage = (page: number) => {
        router.get(
            `/learn/${term.slug}`,
            {
                ...(filters.search ? { search: filters.search } : {}),
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <StudentLayout>
            <div className="mb-6">
                <nav aria-label="Breadcrumb" className="mb-2 text-sm text-muted">
                    <Link href="/learn" className="hover:text-primary-dark">
                        Learn
                    </Link>{' '}
                    / <span className="font-semibold text-ink">{term.name}</span>
                </nav>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-ink sm:text-3xl">{term.name}</h1>
                        <p className="mt-1 text-sm text-muted">{term.description}</p>
                    </div>
                    <Badge tone="green">
                        {summary.completed}/{summary.total} completed
                    </Badge>
                </div>
                <div className="mt-4 max-w-md">
                    <ProgressBar value={summary.percentage} showValue={false} />
                </div>
            </div>

            <SearchBar
                className="mb-5 max-w-md"
                value={search}
                onChange={setSearch}
                onSearch={onSearch}
                placeholder="Search topics…"
            />

            {topics.length === 0 ? (
                <EmptyState
                    title={filters.search ? 'No topics match your search' : 'No topics in this term yet'}
                    description={
                        filters.search
                            ? 'Try a different keyword.'
                            : 'Lessons will appear here once your teacher publishes them.'
                    }
                />
            ) : (
                <>
                    <ol className="space-y-3">
                    {topics.map((topic) => (
                        <li key={topic.id}>
                            <Link href={`/learn/${term.slug}/${topic.slug}`} className="group block">
                                <Card className="flex items-center gap-4 transition group-hover:-translate-y-0.5 group-hover:shadow-soft">
                                    <span
                                        aria-hidden="true"
                                        className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-sm font-bold ${
                                            topic.completed
                                                ? 'bg-primary text-white'
                                                : topic.started
                                                  ? 'bg-accent/40 text-[#8a6d00]'
                                                  : 'bg-primary-light text-primary-dark'
                                        }`}
                                    >
                                        {topic.completed ? <Check size={20} aria-hidden="true" /> : topic.position}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2 className="font-bold text-ink group-hover:text-primary-dark">
                                                {topic.title}
                                            </h2>
                                            {topic.completed && <Badge tone="green">Completed</Badge>}
                                            {topic.started && !topic.completed && <Badge tone="yellow">In progress</Badge>}
                                            {topic.has_activity && <Badge tone="gray">Mini-game</Badge>}
                                        </div>
                                        <p className="mt-0.5 line-clamp-2 text-sm text-muted">
                                            {topic.short_description}
                                        </p>
                                        <p className="mt-1 text-xs text-muted">
                                            ~{topic.estimated_minutes} min
                                            {topic.has_evaluation &&
                                                topic.best_score > 0 &&
                                                ` · best score ${topic.best_score}%`}
                                        </p>
                                    </div>
                                    <span aria-hidden="true" className="text-primary-dark opacity-0 transition group-hover:opacity-100">
                                        <CaretRight size={18} />
                                    </span>
                                </Card>
                            </Link>
                        </li>
                    ))}
                    </ol>
                    <Pagination
                        current={pagination.current_page}
                        last={pagination.last_page}
                        total={pagination.total}
                        noun="topics"
                        onPage={goToPage}
                    />
                </>
            )}

            {canTake && <Card className="mt-8">
                <h2 className="text-lg font-bold text-ink">Section final exam</h2>
                <p className="mt-2 text-sm text-muted">{section_completion.completed} of {section_completion.total} students have completed this term. The exam unlocks for your section when everyone finishes.</p>
                <p className="mt-2 text-sm text-muted">Twice as many questions per topic as the quizzes, with multi-step reasoning and application problems.</p>
                {generation.error && <p role="alert" className="mt-3 text-sm text-red-700">{generation.error}</p>}
                {generating && <GenerationStatus status={generation.status} progress={generation.progress} elapsedSeconds={generation.elapsedSeconds} message={generation.message} label="Preparing your section’s final exam…" />}
                {section_completion.ready && exam_needs_generation && !generating && <Button className="mt-3" onClick={prepareExam}>Retry exam generation</Button>}
                {term_grade && <div className="mt-4 rounded-xl bg-canvas p-4 text-sm">
                    <p>Quiz average: {term_grade.quiz_average ?? 'Pending'}{term_grade.quiz_average !== null && '%'} · Final exam: {term_grade.exam_score ?? 'Pending'}{term_grade.exam_score !== null && '%'}</p>
                    <p className="mt-1 font-bold">Term grade: {term_grade.grade === null ? 'Pending all quizzes and final exam' : `${term_grade.grade}%`}</p>
                    <p className="mt-1 text-xs text-muted">{term_grade.quiz_weight}% quiz average + {term_grade.exam_weight}% final exam. Uses the latest submitted attempt per quiz and exam.</p>
                </div>}
            </Card>}

            {assessment && canTake && !exam_needs_generation && (
                <div className="mt-8">
                    <Card className="border-accent/50 bg-accent/10">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-lg font-bold text-ink">{assessment.title}</h2>
                                <p className="text-sm text-muted">
                                    {assessment.question_count} questions · cumulative across this term
                                </p>
                                {assessment.lock_reason && <p className="mt-2 text-sm font-semibold text-muted">Locked · {assessment.lock_reason}</p>}
                                {assessment.last_result && (
                                    <p className="mt-1 text-sm font-semibold text-primary-dark">
                                        Last result: {assessment.last_result.percentage}% ·{' '}
                                        {assessment.last_result.passed ? 'Passed' : 'Review recommended'}
                                    </p>
                                )}
                            </div>
                            <Link
                                as="button"
                                disabled={assessment.lock_reason !== null}
                                href={`/assessments/${assessment.id}`}
                                className="inline-flex min-h-11 items-center justify-center rounded-full bg-primary-dark px-6 py-3 text-sm font-bold text-white shadow-soft hover:bg-primary-dark/90 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {assessment.lock_reason ? 'Final exam locked' : assessment.last_result ? 'Retake final exam' : 'Take final exam'}
                            </Link>
                        </div>
                    </Card>
                </div>
            )}
        </StudentLayout>
    );
}
