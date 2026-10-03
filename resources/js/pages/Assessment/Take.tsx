import { Link } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import QuestionRunner from '@/components/evaluation/QuestionRunner';
import StudentLayout from '@/layouts/StudentLayout';
import type { Answers, QuestionPayload } from '@/types';

export default function Take({
    assessment,
    questions,
}: {
    assessment: {
        id: number;
        title: string;
        instructions: string | null;
        passing_score: number;
        attempts: number;
        term: { name: string; slug: string };
    };
    questions: QuestionPayload[];
}) {
    const [answers, setAnswers] = useState<Answers>({});
    const backHref = `/learn/${assessment.term.slug}`;

    return (
        <StudentLayout>
            <nav aria-label="Breadcrumb" className="mb-3 text-sm text-muted">
                <Link href="/learn" className="hover:text-primary-dark">
                    Learn
                </Link>{' '}
                /{' '}
                <Link href={backHref} className="hover:text-primary-dark">
                    {assessment.term.name}
                </Link>{' '}
                / <span className="font-semibold text-ink">Assessment</span>
            </nav>

            <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-ink sm:text-3xl">{assessment.title}</h1>
                    <p className="mt-1 text-sm text-muted">{assessment.instructions}</p>
                    <p className="mt-1 text-sm text-muted">
                        {questions.length} questions · estimated {Math.max(3, Math.round(questions.length * 0.75))}{' '}
                        minutes
                    </p>
                </div>
                <div className="flex gap-2">
                    <Badge tone="yellow">Pass at {assessment.passing_score}%</Badge>
                    {assessment.attempts > 0 && (
                        <Badge tone="gray">
                            {assessment.attempts} attempt{assessment.attempts === 1 ? '' : 's'}
                        </Badge>
                    )}
                </div>
            </div>

            <QuestionRunner
                questions={questions}
                answers={answers}
                onChange={setAnswers}
                submitUrl={`/assessments/${assessment.id}`}
                submitLabel="Submit assessment"
                confirmTitle="You are about to submit your assessment."
                confirmDescription="You may not be able to change your answers after submission."
                backHref={backHref}
            />
        </StudentLayout>
    );
}
