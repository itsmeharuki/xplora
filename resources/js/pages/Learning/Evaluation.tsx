import { Link } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Card from '@/components/ui/Card';
import QuestionRunner from '@/components/evaluation/QuestionRunner';
import StudentLayout from '@/layouts/StudentLayout';
import type { Answers, QuestionPayload } from '@/types';

export default function Evaluation({
    term,
    topic,
    evaluation,
    questions,
}: {
    term: { name: string; slug: string };
    topic: { title: string; slug: string };
    evaluation: {
        id: number;
        title: string;
        instructions: string | null;
        passing_score: number;
        attempts: number;
        best_score: number | null;
    };
    questions: QuestionPayload[];
}) {
    const [answers, setAnswers] = useState<Answers>({});
    const backHref = `/learn/${term.slug}/${topic.slug}`;

    return (
        <StudentLayout>
            <nav aria-label="Breadcrumb" className="mb-3 text-sm text-muted">
                <Link href={`/learn/${term.slug}`} className="hover:text-primary-dark">
                    {term.name}
                </Link>{' '}
                /{' '}
                <Link href={backHref} className="hover:text-primary-dark">
                    {topic.title}
                </Link>{' '}
                / <span className="font-semibold text-ink">Evaluation</span>
            </nav>

            <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">{evaluation.title}</h1>
                    <p className="mt-1 text-sm text-muted">{evaluation.instructions}</p>
                </div>
                <div className="flex gap-2">
                    <Badge tone="yellow">Pass at {evaluation.passing_score}%</Badge>
                    {evaluation.attempts > 0 && (
                        <Badge tone="gray">
                            {evaluation.attempts} attempt{evaluation.attempts === 1 ? '' : 's'}
                            {evaluation.best_score !== null ? ` · best ${evaluation.best_score}%` : ''}
                        </Badge>
                    )}
                </div>
            </div>

            <QuestionRunner
                questions={questions}
                answers={answers}
                onChange={setAnswers}
                submitUrl={`${backHref}/evaluation`}
                submitLabel="Submit evaluation"
                confirmTitle="Submit your evaluation?"
                confirmDescription="Your answers will be graded immediately and saved to your progress."
                backHref={backHref}
            />
        </StudentLayout>
    );
}
