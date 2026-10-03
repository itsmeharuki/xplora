import { Link } from '@inertiajs/react';
import Card, { CardTitle } from '@/components/ui/Card';
import AdminLayout from '@/layouts/AdminLayout';
import { formatDate } from '@/lib/utils';

interface Stats {
    terms: number;
    published_topics: number;
    draft_topics: number;
    questions: number;
    students: number;
    assessments: number;
}

export default function Dashboard({
    stats,
    recentActivity,
}: {
    stats: Stats;
    recentActivity: { action: string; actor: string; target: string | null; at: string | null }[];
}) {
    const cards = [
        { label: 'Terms', value: stats.terms, href: '/admin/terms' },
        { label: 'Published topics', value: stats.published_topics, href: '/admin/topics' },
        { label: 'Draft topics', value: stats.draft_topics, href: '/admin/topics' },
        { label: 'Questions', value: stats.questions, href: '/admin/topics' },
        { label: 'Students', value: stats.students, href: '/admin/users' },
        { label: 'Published assessments', value: stats.assessments, href: '/admin/assessments' },
    ];

    return (
        <AdminLayout title="Overview">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {cards.map((card) => (
                    <Link key={card.label} href={card.href}>
                        <Card className="transition hover:-translate-y-0.5 hover:shadow-soft">
                            <p className="text-sm font-semibold text-muted">{card.label}</p>
                            <p className="mt-1 text-3xl font-bold text-primary-dark">{card.value}</p>
                        </Card>
                    </Link>
                ))}
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Quick actions</CardTitle>
                    <div className="mt-4 flex flex-wrap gap-3">
                        <Link href="/admin/terms" className="rounded-full bg-primary-dark px-5 py-2.5 text-sm font-semibold text-white">
                            Add term
                        </Link>
                        <Link href="/admin/topics" className="rounded-full border border-line bg-white px-5 py-2.5 text-sm font-semibold text-primary-dark">
                            Manage topics
                        </Link>
                        <Link href="/admin/assessments" className="rounded-full border border-line bg-white px-5 py-2.5 text-sm font-semibold text-primary-dark">
                            Assessments
                        </Link>
                    </div>
                </Card>

                <Card>
                    <CardTitle>Recent administration activity</CardTitle>
                    {recentActivity.length === 0 ? (
                        <p className="mt-3 text-sm text-muted">No administrative changes recorded yet.</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-line text-sm">
                            {recentActivity.map((item, index) => (
                                <li key={index} className="flex items-center justify-between gap-3 py-2.5">
                                    <span className="font-semibold text-ink">{item.action}</span>
                                    <span className="text-muted">
                                        {item.actor} · {formatDate(item.at)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </AdminLayout>
    );
}
