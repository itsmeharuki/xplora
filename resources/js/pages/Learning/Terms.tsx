import { Link } from '@inertiajs/react';
import Badge from '@/components/ui/Badge';
import Card from '@/components/ui/Card';
import ProgressBar from '@/components/ui/ProgressBar';
import { EmptyState } from '@/components/ui/States';
import StudentLayout from '@/layouts/StudentLayout';

interface TermCard {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    topic_count: number;
    completed: number;
    percentage: number;
    has_assessment: boolean;
}

export default function Terms({ terms }: { terms: TermCard[] }) {
    return (
        <StudentLayout>
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-ink sm:text-3xl">Choose a term</h1>
                <p className="mt-1 text-sm text-muted">Each term is a guided path of topics.</p>
            </div>

            {terms.length === 0 ? (
                <EmptyState
                    title="No terms available yet"
                    description="Your teacher has not published any terms. Check back soon."
                />
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {terms.map((term) => (
                        <Link key={term.id} href={`/learn/${term.slug}`} className="group">
                            <Card className="h-full transition group-hover:-translate-y-1 group-hover:shadow-soft">
                                <div className="flex items-start justify-between gap-3">
                                    <h2 className="text-lg font-bold text-ink group-hover:text-primary-dark">
                                        {term.name}
                                    </h2>
                                    {term.has_assessment && <Badge tone="yellow">Assessment</Badge>}
                                </div>
                                <p className="mt-2 line-clamp-3 text-sm text-muted">
                                    {term.description ?? 'No description yet.'}
                                </p>
                                <div className="mt-5">
                                    <ProgressBar label={`${term.completed}/${term.topic_count} topics`} value={term.percentage} />
                                </div>
                            </Card>
                        </Link>
                    ))}
                </div>
            )}
        </StudentLayout>
    );
}
