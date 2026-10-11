import { CalendarBlank, Plus, UsersThree } from '@phosphor-icons/react';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
import Modal from '@/components/ui/Modal';
import SearchBar from '@/components/ui/SearchBar';
import { EmptyState } from '@/components/ui/States';
import AdminLayout from '@/layouts/AdminLayout';
import { cn } from '@/lib/utils';

interface SectionOption {
    id: number;
    grade_level: string;
    name: string;
}

interface UserRow {
    id: number;
    username: string;
    display_name: string | null;
    role: string;
    role_label: string;
    approval_status: 'pending' | 'approved' | 'rejected';
    email: string | null;
    id_number: string | null;
    grade_level: string | null;
    section: string | null;
    topics_completed: number;
    sections: SectionOption[];
    last_login_at: string | null;
    created_at: string;
}

interface TeacherRow {
    id: number;
    username: string;
    display_name: string | null;
    section_ids: number[];
}

export default function Users({
    users,
    sections,
    teachers,
    filters,
    pagination,
    summary,
}: {
    users: UserRow[];
    sections: SectionOption[];
    teachers: TeacherRow[];
    filters: { search?: string; status: string };
    summary: { pending: number; approved: number; rejected: number };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [rejectTarget, setRejectTarget] = useState<UserRow | null>(null);
    const [reviewing, setReviewing] = useState<{ id: number; status: 'approved' | 'rejected' } | null>(null);
    const statusFilters = [
        { value: 'all', label: 'All', count: summary.pending + summary.approved + summary.rejected },
        { value: 'pending', label: 'Pending', count: summary.pending },
        { value: 'approved', label: 'Active', count: summary.approved },
        { value: 'rejected', label: 'Rejected', count: summary.rejected },
    ];

    const reviewAccount = (user: UserRow, status: 'approved' | 'rejected') => {
        router.patch(`/admin/users/${user.id}/approval`, { approval_status: status }, {
            preserveScroll: true,
            onStart: () => setReviewing({ id: user.id, status }),
            onSuccess: () => setRejectTarget(null),
            onFinish: () => setReviewing(null),
        });
    };

    const goToPage = (page: number) => {
        router.get(
            '/admin/users',
            {
                ...(filters.search ? { search: filters.search } : {}),
                status: filters.status,
                page,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const [teacherForm, setTeacherForm] = useState({
        username: '',
        display_name: '',
        password: '',
    });

    const [sectionForm, setSectionForm] = useState({ grade_level: '', name: '' });

    const [assignee, setAssignee] = useState<string>(teachers[0]?.id ? String(teachers[0].id) : '');
    const [picked, setPicked] = useState<number[]>(
        teachers[0]?.id ? teachers[0].section_ids : [],
    );

    const selectTeacher = (value: string) => {
        setAssignee(value);
        const teacher = teachers.find((item) => String(item.id) === value);
        setPicked(teacher ? teacher.section_ids : []);
    };

    const toggleSection = (sectionId: number) => {
        setPicked((current) =>
            current.includes(sectionId)
                ? current.filter((id) => id !== sectionId)
                : [...current, sectionId],
        );
    };

    const saveSections = () => {
        if (!assignee) return;

        router.patch(
            `/admin/users/${assignee}/sections`,
            { sections: picked },
            { preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Users">
            <p className="-mt-2 mb-5 text-sm leading-relaxed text-muted">
                Accept new registrations here. Pending and rejected accounts cannot sign in.
            </p>
            <Card>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle>Accounts</CardTitle>
                    <SearchBar
                        className="w-full sm:w-auto sm:max-w-md"
                        value={search}
                        onChange={setSearch}
                        onSearch={(value) => {
                            setSearch(value);
                            router.get('/admin/users', { ...(value ? { search: value } : {}), status: filters.status }, { preserveState: true, preserveScroll: true });
                        }}
                        placeholder="Name, username or email…"
                    />
                </div>
                <div role="group" aria-label="Account status" className="mt-4 flex flex-wrap gap-2">
                    {statusFilters.map((status) => (
                        <button
                            key={status.value}
                            type="button"
                            aria-pressed={filters.status === status.value}
                            onClick={() => router.get('/admin/users', { status: status.value, ...(filters.search ? { search: filters.search } : {}) }, { preserveState: true, preserveScroll: true })}
                            className={cn('inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold transition', filters.status === status.value ? 'border-primary bg-primary-light text-primary-dark' : 'border-line text-muted hover:border-primary hover:text-primary-dark')}
                        >
                            {status.label}
                            <span className="rounded-full bg-canvas px-2 py-0.5 text-xs">{status.count}</span>
                        </button>
                    ))}
                </div>
                {summary.pending > 0 && (
                    <p className="mt-3 text-sm font-semibold text-primary-dark">{summary.pending} registration{summary.pending === 1 ? '' : 's'} waiting for your decision.</p>
                )}
                {users.length === 0 ? (
                    <EmptyState
                        className="mt-4 py-8"
                        icon={UsersThree}
                        title={filters.search ? 'No matching accounts' : filters.status === 'pending' ? 'No registrations waiting' : 'No accounts in this list'}
                        description={filters.search ? 'Try another name or clear the search.' : 'New registrations appear under Pending. Accepted accounts appear under Active.'}
                    />
                ) : (
                    <ul className="mt-4 space-y-3">
                        {users.map((user) => (
                            <li key={user.id} className="rounded-2xl border border-line p-4" data-account={user.username}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0 flex-1">
                                        <h3 className="break-words text-sm font-bold text-ink">{user.display_name || user.username}</h3>
                                        <p className="break-words text-xs text-muted">@{user.username} · {user.role_label}</p>
                                        {user.email && <p className="mt-1 break-words text-xs text-muted">{user.email}</p>}
                                    </div>
                                    <Badge tone={user.approval_status === 'pending' ? 'yellow' : user.approval_status === 'approved' ? 'green' : 'red'}>
                                        {user.approval_status === 'approved' ? 'Active' : user.approval_status === 'pending' ? 'Pending' : 'Rejected'}
                                    </Badge>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs leading-relaxed text-muted">
                                    {user.id_number && <span className="break-all">ID: {user.id_number}</span>}
                                    {(user.grade_level || user.section) && <span className="min-w-0 break-words">{[user.grade_level, user.section].filter(Boolean).join(' · ')}</span>}
                                    <span>Registered {user.created_at}</span>
                                </div>
                                {user.role === 'teacher' && (
                                    <p className="mt-2 break-words text-xs text-muted">Sections: {user.sections.length > 0 ? user.sections.map((section) => section.name).join(', ') : 'None assigned'}</p>
                                )}
                                {(user.approval_status !== 'approved' || user.role === 'student') && (
                                    <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3">
                                        {user.approval_status === 'pending' ? (
                                            <>
                                                <Button aria-label={`Accept ${user.username}`} disabled={reviewing !== null} loading={reviewing?.id === user.id && reviewing.status === 'approved'} onClick={() => reviewAccount(user, 'approved')}>Accept</Button>
                                                <Button variant="secondary" aria-label={`Reject ${user.username}`} disabled={reviewing !== null} onClick={() => setRejectTarget(user)}>Reject</Button>
                                                <span className="text-xs text-muted">Cannot sign in yet</span>
                                            </>
                                        ) : user.approval_status === 'approved' ? (
                                            <Link href={`/admin/students/${user.id}`} className="action-control action-secondary px-4">Progress</Link>
                                        ) : <span className="text-xs text-muted">Registration rejected. Sign-in is disabled.</span>}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination current={pagination.current_page} last={pagination.last_page} total={pagination.total} noun="accounts" onPage={goToPage} />
            </Card>

            <Modal
                open={rejectTarget !== null}
                title={`Reject @${rejectTarget?.username ?? ''}?`}
                description="This registration will be rejected and the account will not be able to sign in."
                confirmLabel="Reject account"
                onConfirm={() => { if (rejectTarget && !reviewing) reviewAccount(rejectTarget, 'rejected'); }}
                onCancel={() => { if (!reviewing) setRejectTarget(null); }}
                busy={reviewing !== null}
            />

            <details className="group mt-6">
                <summary className="action-control action-secondary w-fit cursor-pointer">Teachers & sections</summary>
                <div className="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Create a teacher account */}
                    <Card>
                        <CardTitle>Create teacher account</CardTitle>
                        <p className="mt-1 text-sm text-muted">
                            Students register themselves — staff logins are created here.
                        </p>
                        <form
                            className="mt-4 space-y-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.post('/admin/users', teacherForm, {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        setTeacherForm({ username: '', display_name: '', password: '' }),
                                });
                            }}
                        >
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <Input
                                    label="Username"
                                    name="username"
                                    value={teacherForm.username}
                                    onChange={(event) =>
                                        setTeacherForm({ ...teacherForm, username: event.target.value })
                                    }
                                    required
                                />
                                <Input
                                    label="Display name (optional)"
                                    name="display_name"
                                    value={teacherForm.display_name}
                                    onChange={(event) =>
                                        setTeacherForm({ ...teacherForm, display_name: event.target.value })
                                    }
                                />
                            </div>
                            <Input
                                label="Temporary password"
                                name="password"
                                type="password"
                                autoComplete="new-password"
                                hint="At least 8 characters — the teacher can change it later."
                                value={teacherForm.password}
                                onChange={(event) =>
                                    setTeacherForm({ ...teacherForm, password: event.target.value })
                                }
                                required
                            />
                            <Button type="submit" className="gap-2">
                                <Plus size={16} weight="duotone" aria-hidden="true" />
                                Create teacher
                            </Button>
                        </form>
                    </Card>

                    {/* Class sections */}
                    <Card>
                        <CardTitle>Class sections</CardTitle>
                        <p className="mt-1 text-sm text-muted">
                            Students pick a section when they register; teachers are assigned them below.
                        </p>

                        {sections.length === 0 ? (
                            <EmptyState
                                icon={CalendarBlank}
                                title="No sections yet"
                                description="Add at least one so students can register."
                                className="mt-3 py-8"
                            />
                        ) : (
                            <ul className="mt-4 flex flex-wrap gap-2">
                                {sections.map((section) => (
                                    <li key={section.id}>
                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-line bg-canvas px-3 py-1.5 text-sm font-semibold text-ink">
                                            <span className="text-muted">{section.grade_level}</span>
                                            {section.name}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}

                        <form
                            className="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.post('/admin/sections', sectionForm, {
                                    preserveScroll: true,
                                    onSuccess: () => setSectionForm({ grade_level: '', name: '' }),
                                });
                            }}
                        >
                            <Input
                                className="w-40"
                                label="Grade level"
                                placeholder="Grade 10"
                                value={sectionForm.grade_level}
                                onChange={(event) =>
                                    setSectionForm({ ...sectionForm, grade_level: event.target.value })
                                }
                                required
                            />
                            <Input
                                className="w-40"
                                label="Section name"
                                placeholder="Amarillo"
                                hint="Must be unique."
                                value={sectionForm.name}
                                onChange={(event) =>
                                    setSectionForm({ ...sectionForm, name: event.target.value })
                                }
                                required
                            />
                            <Button type="submit" variant="secondary" className="gap-2">
                                <Plus size={16} weight="duotone" aria-hidden="true" />
                                Add section
                            </Button>
                        </form>
                    </Card>
                </div>

                {/* Assign sections to a teacher */}
                <Card className="mt-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Assign sections to a teacher</CardTitle>
                        <span className="text-sm font-semibold text-muted">
                            {teachers.length} teacher{teachers.length === 1 ? '' : 's'}
                        </span>
                    </div>

                    {teachers.length === 0 ? (
                        <EmptyState
                            icon={UsersThree}
                            title="No teachers yet"
                            description="Create a teacher account above, then assign the sections they handle."
                            className="mt-3 py-8"
                        />
                    ) : (
                        <div className="mt-4 grid gap-5 lg:grid-cols-[minmax(0,260px)_1fr]">
                            <Select
                                label="Teacher"
                                value={assignee}
                                onChange={(event) => selectTeacher(event.target.value)}
                            >
                                {teachers.map((teacher) => (
                                    <option key={teacher.id} value={String(teacher.id)}>
                                        {teacher.display_name || teacher.username} (@{teacher.username})
                                    </option>
                                ))}
                            </Select>

                            <div>
                                <p className="mb-2 text-sm font-semibold text-ink">Sections handled</p>
                                {sections.length === 0 ? (
                                    <p className="text-sm text-muted">
                                        No sections to assign yet — add one in the card above.
                                    </p>
                                ) : (
                                    <div className="flex flex-wrap gap-2">
                                        {sections.map((section) => {
                                            const active = picked.includes(section.id);

                                            return (
                                                <button
                                                    key={section.id}
                                                    type="button"
                                                    aria-pressed={active}
                                                    onClick={() => toggleSection(section.id)}
                                                    className={cn(
                                                        'rounded-full border px-4 py-2 text-sm font-semibold transition',
                                                        active
                                                            ? 'border-primary bg-primary-light text-primary-dark'
                                                            : 'border-line bg-white text-muted hover:border-primary/50',
                                                    )}
                                                >
                                                    {section.grade_level} · {section.name}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}

                                <div className="mt-4">
                                    <Button onClick={saveSections} disabled={!assignee}>
                                        Save sections
                                    </Button>
                                </div>
                            </div>
                        </div>
                    )}
                </Card>

            </details>
        </AdminLayout>
    );
}
