import { ArrowsClockwise, Check, Compass, Trophy } from '@phosphor-icons/react';
import { Link, usePage } from '@inertiajs/react';
import Badge from '@/components/ui/Badge';
import Card from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import AnswerFeedback, { type ResultAnswer } from '@/components/evaluation/AnswerFeedback';
import StudentLayout from '@/layouts/StudentLayout';
import { formatDate } from '@/lib/utils';
import type { SharedProps } from '@/types';

export default function Result({
    kind,
    title,
    result,
    context,
    answers,
}: {
    kind: 'evaluation' | 'assessment';
    title: string;
    result: {
        score: number;
        max_score: number;
        percentage: number;
        passed: boolean;
        submitted_at: string | null;
        passing_score: number;
    };
    context: { term_slug?: string | null; topic_slug?: string | null; topic_title?: string | null } | null;
    answers: ResultAnswer[];
}) {
    const canTakeQuizzes = usePage<SharedProps>().props.auth.user?.can_take_quizzes;
    const backHref =
        kind === 'evaluation' && context?.term_slug && context.topic_slug
            ? `/learn/${context.term_slug}/${context.topic_slug}`
            : context?.term_slug
              ? `/learn/${context.term_slug}`
              : '/learn';

    const retryHref =
        canTakeQuizzes && kind === 'evaluation' && context?.term_slug && context.topic_slug
            ? `${backHref}/evaluation`
            : null;

    return (
        <StudentLayout>
            <Card className="text-center">
                <div
                    aria-hidden="true"
                    className={`mx-auto flex h-16 w-16 items-center justify-center rounded-full ${
                        result.passed ? 'bg-accent/30 text-[#8a6d00]' : 'bg-primary-light text-primary-dark'
                    }`}
                >
                    {result.passed ? <Trophy size={36} /> : <Compass size={36} />}
                </div>
                <h1 className="mt-3 text-2xl font-bold text-ink">
                    {result.passed ? 'Great work!' : 'Keep practicing'}
                </h1>
                <p className="mt-1 text-sm text-muted">
                    {title} · {formatDate(result.submitted_at)}
                </p>

                <div className="mx-auto mt-5 max-w-sm">
                    <ProgressBar value={result.percentage} label="Your score" />
                </div>

                <p className="mt-4 text-3xl font-bold text-primary-dark">
                    {result.score}/{result.max_score}
                </p>
                <p className="text-sm text-muted">
                    {result.passed ? 'Passed' : 'Not passed yet'} · current passing score {result.passing_score}%
                </p>

                <div className="mt-6 flex flex-col items-center justify-center gap-3 sm:flex-row">
                    <Link href={backHref} className="w-full sm:w-auto">
                        <ButtonSecondary>Back to topic</ButtonSecondary>
                    </Link>
                    {retryHref && (
                        <Link href={retryHref} className="w-full sm:w-auto">
                            <PrimaryLink>Try again</PrimaryLink>
                        </Link>
                    )}
                </div>

                <div className="mt-4">
                    <Badge tone={result.passed ? 'green' : 'yellow'}>
                        {result.passed ? (
                            <>
                                <Check size={14} aria-hidden="true" /> Passed
                            </>
                        ) : (
                            <>
                                <ArrowsClockwise size={14} aria-hidden="true" /> Retake anytime
                            </>
                        )}
                    </Badge>
                </div>
            </Card>

            <section aria-labelledby="feedback-heading" className="mt-6">
                <h2 id="feedback-heading" className="mb-3 text-lg font-bold text-ink">
                    Answer review
                </h2>
                <AnswerFeedback answers={answers} />
            </section>
        </StudentLayout>
    );
}

function ButtonSecondary({ children }: { children: React.ReactNode }) {
    return (
        <span className="inline-flex min-h-11 w-full items-center justify-center rounded-full border border-primary-dark/25 bg-white px-6 py-2.5 text-sm font-semibold text-primary-dark hover:border-primary-dark/50 sm:w-auto">
            {children}
        </span>
    );
}

function PrimaryLink({ children }: { children: React.ReactNode }) {
    return (
        <span className="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary-dark px-6 py-2.5 text-sm font-semibold text-white shadow-soft hover:bg-primary-dark/90 sm:w-auto">
            {children}
        </span>
    );
}
