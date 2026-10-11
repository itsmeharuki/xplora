import { CalendarBlank, Plus, UsersThree } from '@phosphor-icons/react';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import Pagination from '@/components/ui/Pagination';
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
    roles,
    sections,
    teachers,
    filters,
    pagination,
}: {
    users: UserRow[];
    roles: { value: string; label: string }[];
    sections: SectionOption[];
    teachers: TeacherRow[];
    filters: { search?: string };
    pagination: { current_page: number; last_page: number; total: number };
}) {
    const [search, setSearch] = useState(filters.search ?? '');

    const goToPage = (page: number) => {
        router.get(
            '/admin/users',
            {
                ...(filters.search ? { search: filters.search } : {}),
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

    const changeRole = (userId: number, role: string) => {
        router.patch(`/admin/users/${userId}/role`, { role }, { preserveScroll: true });
    };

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
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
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

            {/* Account list */}
            <Card className="mt-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <CardTitle>{pagination.total} accounts</CardTitle>
                    <SearchBar
                        className="max-w-md"
                        value={search}
                        onChange={setSearch}
                        onSearch={(value) => {
                            setSearch(value);
                            router.get('/admin/users', value ? { search: value } : {}, { preserveState: true });
                        }}
                        placeholder="Search username, name, email or role…"
                    />
                </div>

                <div className="mt-4 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs uppercase tracking-wide text-muted">
                                <th className="py-2 pr-3">Username</th>
                                <th className="py-2 pr-3">Display name</th>
                                <th className="py-2 pr-3">Role</th>
                                <th className="py-2 pr-3">Sections handled</th>
                                <th className="py-2 pr-3">Topics done</th>
                                <th className="py-2">Change role</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {users.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="py-6 text-center text-muted">
                                        No users match that search.
                                    </td>
                                </tr>
                            )}
                            {users.map((user) => (
                                <tr key={user.id}>
                                    <td className="py-3 pr-3 font-semibold text-ink">{user.username}</td>
                                    <td className="py-3 pr-3 text-muted">{user.display_name ?? '—'}</td>
                                    <td className="py-3 pr-3">
                                        <Badge tone={user.role === 'student' ? 'gray' : 'yellow'}>
                                            {user.role_label}
                                        </Badge>
                                    </td>
                                    <td className="py-3 pr-3">
                                        {user.role === 'teacher' ? (
                                            user.sections.length === 0 ? (
                                                <span className="text-xs font-semibold text-[#8a6d00]">
                                                    None assigned
                                                </span>
                                            ) : (
                                                <span className="flex flex-wrap gap-1">
                                                    {user.sections.map((section) => (
                                                        <span
                                                            key={section.id}
                                                            className="rounded-full bg-primary-light px-2 py-0.5 text-xs font-semibold text-primary-dark"
                                                        >
                                                            {section.name}
                                                        </span>
                                                    ))}
                                                </span>
                                            )
                                        ) : (
                                            <span className="text-muted">—</span>
                                        )}
                                    </td>
                                    <td className="py-3 pr-3 text-muted">{user.topics_completed}</td>
                                    <td className="py-3">
                                        <Select
                                            className="w-48"
                                            value={user.role}
                                            onChange={(event) => changeRole(user.id, event.target.value)}
                                            aria-label={`Role for ${user.username}`}
                                        >
                                            {roles.map((role) => (
                                                <option key={role.value} value={role.value}>
                                                    {role.label}
                                                </option>
                                            ))}
                                        </Select>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                <Pagination
                    current={pagination.current_page}
                    last={pagination.last_page}
                    total={pagination.total}
                    noun="accounts"
                    onPage={goToPage}
                />
            </Card>
        </AdminLayout>
    );
}
