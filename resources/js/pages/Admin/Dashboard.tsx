import {
    ArrowRight,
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
import { Link, usePage } from '@inertiajs/react';
import DashboardGuide from '@/components/DashboardGuide';
import Card, { CardTitle } from '@/components/ui/Card';
import StatCard from '@/components/ui/StatCard';
import { EmptyState } from '@/components/ui/States';
import AdminLayout from '@/layouts/AdminLayout';
import { cn, relativeTime } from '@/lib/utils';
import type { SharedProps } from '@/types';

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
    const canManageUsers = usePage<SharedProps>().props.auth.user?.can_manage_system ?? false;
    const nextStep = stats.terms === 0
        ? { title: 'Start by creating a term', description: 'A term groups your topics. Create one, then add lessons and practice questions.', href: '/admin/terms', action: 'Create your first term' }
        : stats.published_topics + stats.draft_topics === 0
          ? { title: 'Add your first topic', description: 'Choose a term, create a topic, then open its editor to add the lesson and practice.', href: '/admin/topics', action: 'Add a topic' }
          : stats.draft_topics > 0
            ? { title: 'Get your draft topics ready', description: 'Open a topic marked Draft to review its lesson, evaluation and mini-game before publishing.', href: '/admin/topics', action: 'Manage draft topics' }
            : { title: 'See how your students are doing', description: 'Open a student to see completed topics, scores and submitted answers.', href: '/admin/students', action: 'View student progress' };
    const actions = [
        { title: 'Organize terms', description: 'Create terms and choose their order.', href: '/admin/terms', icon: CalendarBlank },
        { title: 'Manage topics & lessons', description: 'Edit lessons, questions and publishing status.', href: '/admin/topics', icon: Notebook },
        { title: 'Build term assessments', description: 'Choose questions for end-of-term tests.', href: '/admin/assessments', icon: ClipboardText },
        { title: 'View student progress', description: 'Open a student to review scores and answers.', href: '/admin/students', icon: UsersThree },
        ...(canManageUsers ? [{ title: 'Manage users & sections', description: 'Create accounts and assign teachers to classes.', href: '/admin/users', icon: UsersThree }] : []),
    ];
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
        { label: 'Questions', value: stats.questions, icon: ListChecks, href: '/admin/topics', hint: 'Edit inside a topic' },
        { label: 'Students', value: stats.students, icon: UsersThree, href: '/admin/students', hint: 'View learning progress' },
        {
            label: 'Assessments',
            value: stats.assessments,
            icon: ClipboardText,
            href: '/admin/assessments',
            hint: 'Published term tests',
        },
    ];

    return (
        <AdminLayout title="Admin dashboard">
            <p className="-mt-2 mb-6 text-sm leading-relaxed text-muted">
                Manage learning content and follow student progress. Start with the suggested action below.
            </p>

            <section aria-labelledby="admin-next-heading" className="study-banner mb-5 rounded-3xl p-5 sm:p-6">
                <p className="text-xs font-semibold uppercase tracking-wide text-white/75">Your next step</p>
                <h2 id="admin-next-heading" className="mt-2 text-xl font-bold sm:text-2xl">{nextStep.title}</h2>
                <p className="mt-2 max-w-2xl text-sm leading-relaxed text-white/90">{nextStep.description}</p>
                <Link href={nextStep.href} className="action-control mt-4 bg-white text-primary-dark hover:bg-primary-light focus-visible:outline-white">
                    {nextStep.action}
                    <ArrowRight size={18} aria-hidden="true" />
                </Link>
            </section>

            <div className="mb-6">
                <DashboardGuide title="New here? How to set up learning content" defaultOpen={stats.terms === 0} steps={[
                    { title: 'Create a term', description: 'Terms group related topics, such as Term 1 and Term 2.', href: '/admin/terms', action: 'Open terms' },
                    { title: 'Prepare each topic', description: 'Add the lesson, evaluation questions and any mini-game in the topic editor.', href: '/admin/topics', action: 'Open topics' },
                    { title: 'Publish, then monitor', description: 'Check the content and publish both its term and topic. Open Students to review submitted work.', href: '/admin/students', action: 'View student progress' },
                ]} />
            </div>

            <h2 className="mb-3 text-lg font-semibold text-ink">Platform at a glance</h2>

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
                        Open topics
                    </span>
                </Link>
            )}

            <div className="stagger-enter mt-6 grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Quick actions</CardTitle>
                    <div className="mt-4 grid gap-2">
                        {actions.map((action) => (
                            <Link key={action.href} href={action.href} className="group flex min-h-16 items-center gap-3 rounded-2xl border border-line p-3 transition hover:border-primary hover:bg-canvas">
                                <action.icon size={22} className="shrink-0 text-primary-dark" aria-hidden="true" />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-ink">{action.title}</span>
                                    <span className="mt-1 block text-xs leading-relaxed text-muted">{action.description}</span>
                                </span>
                                <ArrowRight size={18} className="shrink-0 text-primary-dark" aria-hidden="true" />
                            </Link>
                        ))}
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
                                                {item.action.replace(/[._-]+/g, ' ').replace(/^./, (letter) => letter.toUpperCase())}
                                            </span>
                                            <span className="block truncate text-xs text-muted">
                                                {item.actor}
                                                {item.target ? ` · ${item.target.split('\\').pop()}` : ''}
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
