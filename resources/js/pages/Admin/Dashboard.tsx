import {
    CalendarBlank,
    ClipboardText,
    ListChecks,
    NotePencil,
    Notebook,
    PencilSimple,
    Plus,
    SquaresFour,
    UsersThree,
    WarningCircle,
} from '@phosphor-icons/react';
import { Link } from '@inertiajs/react';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import StatCard from '@/components/ui/StatCard';
import { EmptyState } from '@/components/ui/States';
import AdminLayout from '@/layouts/AdminLayout';
import { cn, relativeTime } from '@/lib/utils';

interface Stats {
    terms: number;
    published_topics: number;
    draft_topics: number;
    questions: number;
    students: number;
    assessments: number;
}

/** Pick a tint + icon for an audit action such as "topic.created". */
function actionStyle(action: string) {
    const normalized = action.toLowerCase();

    if (normalized.includes('delet') || normalized.includes('remov')) {
        return { icon: WarningCircle, chip: 'bg-red-50 text-red-600' };
    }

    if (normalized.includes('creat') || normalized.includes('add')) {
        return { icon: Plus, chip: 'bg-primary-light text-primary-dark' };
    }

    if (normalized.includes('publish')) {
        return { icon: SquaresFour, chip: 'bg-primary-light text-primary-dark' };
    }

    return { icon: NotePencil, chip: 'bg-gray-100 text-muted' };
}

export default function Dashboard({
    stats,
    recentActivity,
}: {
    stats: Stats;
    recentActivity: { action: string; actor: string; target: string | null; at: string | null }[];
}) {
    const cards = [
        { label: 'Terms', value: stats.terms, icon: CalendarBlank, href: '/admin/terms' },
        {
            label: 'Published topics',
            value: stats.published_topics,
            icon: Notebook,
            href: '/admin/topics',
        },
        {
            label: 'Draft topics',
            value: stats.draft_topics,
            icon: PencilSimple,
            href: '/admin/topics',
            tone: 'accent' as const,
            hint: stats.draft_topics > 0 ? 'Not visible to students' : 'Nothing in progress',
        },
        { label: 'Questions', value: stats.questions, icon: ListChecks, href: '/admin/topics' },
        { label: 'Students', value: stats.students, icon: UsersThree, href: '/admin/users' },
        {
            label: 'Assessments',
            value: stats.assessments,
            icon: ClipboardText,
            href: '/admin/assessments',
        },
    ];

    return (
        <AdminLayout title="Overview">
            <p className="-mt-2 mb-6 text-sm leading-relaxed text-muted">
                A snapshot of your curriculum and the latest changes made by your team.
            </p>

            <div className="stagger-enter grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                {cards.map((card) => (
                    <StatCard
                        key={card.label}
                        icon={card.icon}
                        value={card.value}
                        label={card.label}
                        hint={card.hint}
                        tone={card.tone}
                        href={card.href}
                    />
                ))}
            </div>

            {stats.draft_topics > 0 && (
                <Link
                    href="/admin/topics"
                    className="group mt-4 flex items-center gap-3 rounded-3xl border border-accent/40 bg-accent/10 px-4 py-3.5 transition hover:-translate-y-0.5 hover:shadow-card"
                >
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-accent/30 text-[#8a6d00]">
                        <PencilSimple size={20} weight="duotone" aria-hidden="true" />
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="block text-sm font-bold text-ink">
                            {stats.draft_topics} draft{' '}
                            {stats.draft_topics === 1 ? 'topic needs' : 'topics need'} your attention
                        </span>
                        <span className="block text-xs text-muted">
                            Drafts stay hidden from students until you publish them.
                        </span>
                    </span>
                    <span className="shrink-0 text-xs font-bold text-[#8a6d00] group-hover:underline">
                        Review
                    </span>
                </Link>
            )}

            <div className="stagger-enter mt-6 grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Quick actions</CardTitle>
                    <div className="mt-4 flex flex-wrap gap-3">
                        <Link href="/admin/terms">
                            <Button className="gap-2">
                                <Plus size={16} weight="duotone" aria-hidden="true" />
                                Add term
                            </Button>
                        </Link>
                        <Link href="/admin/topics">
                            <Button variant="secondary" className="gap-2">
                                <Notebook size={16} weight="duotone" aria-hidden="true" />
                                Manage topics
                            </Button>
                        </Link>
                        <Link href="/admin/assessments">
                            <Button variant="secondary" className="gap-2">
                                <ClipboardText size={16} weight="duotone" aria-hidden="true" />
                                Assessments
                            </Button>
                        </Link>
                    </div>
                </Card>

                <Card>
                    <CardTitle>Recent administration activity</CardTitle>
                    {recentActivity.length === 0 ? (
                        <EmptyState
                            icon={NotePencil}
                            title="No changes recorded yet"
                            description="Edits to terms, topics and assessments will be listed here."
                            className="mt-3 py-8"
                        />
                    ) : (
                        <ul className="mt-4 space-y-1">
                            {recentActivity.map((item, index) => {
                                const style = actionStyle(item.action);
                                const Icon = style.icon;

                                return (
                                    <li
                                        key={index}
                                        className="flex items-center gap-3 rounded-2xl px-2 py-2 transition hover:bg-canvas"
                                    >
                                        <span
                                            className={cn(
                                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-xl',
                                                style.chip,
                                            )}
                                        >
                                            <Icon size={18} weight="duotone" aria-hidden="true" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-semibold text-ink">
                                                {item.action}
                                            </span>
                                            <span className="block truncate text-xs text-muted">
                                                {item.actor}
                                                {item.target ? ` · ${item.target}` : ''}
                                            </span>
                                        </span>
                                        <span
                                            className="shrink-0 text-[11px] font-medium text-muted"
                                            title={item.at ?? undefined}
                                        >
                                            {relativeTime(item.at)}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </Card>
            </div>
        </AdminLayout>
    );
}
