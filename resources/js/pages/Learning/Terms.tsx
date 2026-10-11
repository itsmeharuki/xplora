import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Card from '@/components/ui/Card';
import Pagination from '@/components/ui/Pagination';
import ProgressBar from '@/components/ui/ProgressBar';
import SearchBar from '@/components/ui/SearchBar';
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
    locked: boolean;
}

export default function Terms({
    terms,
    filters,
    pagination,
}: {
    terms: TermCard[];
    filters: { search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    const onSearch = (value: string) => {
        setSearch(value);
        router.get('/learn', value ? { search: value } : {}, { preserveState: true, preserveScroll: true });
    };

    const goToPage = (page: number) => {
        router.get(
            '/learn',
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
                <h1 className="text-2xl font-bold text-ink sm:text-3xl">Choose a term</h1>
                <p className="mt-1 text-sm text-muted">Each term is a guided path of topics.</p>
            </div>

            <SearchBar
                className="mb-5 max-w-md"
                value={search}
                onChange={setSearch}
                onSearch={onSearch}
                placeholder="Search terms…"
            />

            {terms.length === 0 ? (
                <EmptyState
                    title={filters.search ? 'No terms match your search' : 'No terms available yet'}
                    description={
                        filters.search
                            ? 'Try a different keyword.'
                            : 'Your teacher has not published any terms. Check back soon.'
                    }
                />
            ) : (
                <>
                    <div className="stagger-enter grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {terms.map((term) => (
                        <Link key={term.id} as="button" disabled={term.locked} href={`/learn/${term.slug}`} className="group w-full text-left disabled:cursor-not-allowed">
                            <Card className="h-full transition group-hover:-translate-y-0.5 group-hover:border-primary-dark/20 group-hover:shadow-soft">
                                <div className="flex items-start justify-between gap-3">
                                    <h2 className="text-lg font-bold text-ink group-hover:text-primary-dark">
                                        {term.name}
                                    </h2>
                                    {term.locked ? <Badge tone="gray">Locked</Badge> : term.has_assessment && <Badge tone="yellow">Assessment</Badge>}
                                </div>
                                <p className="mt-2 line-clamp-3 text-sm leading-relaxed text-muted">
                                    {term.description ?? 'No description yet.'}
                                </p>
                                <div className="mt-5">
                                    <ProgressBar label={`${term.completed}/${term.topic_count} topics`} value={term.percentage} />
                                </div>
                                {term.locked && <p className="mt-3 text-xs text-muted">Your teacher will unlock this term when your section is ready.</p>}
                            </Card>
                        </Link>
                    ))}
                    </div>
                    <Pagination
                        current={pagination.current_page}
                        last={pagination.last_page}
                        total={pagination.total}
                        noun="terms"
                        onPage={goToPage}
                    />
                </>
            )}
        </StudentLayout>
    );
}
