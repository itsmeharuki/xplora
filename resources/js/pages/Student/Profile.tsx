import { SignOut } from '@phosphor-icons/react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Avatar from '@/components/ui/Avatar';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select } from '@/components/ui/FormField';
import StudentLayout from '@/layouts/StudentLayout';
import { avatarChoices } from '@/lib/avatars';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface ProfileData {
    username: string;
    display_name: string | null;
    email: string | null;
    avatar: string | null;
    grade_level: string | null;
    section: string | null;
    role: string;
    role_label: string;
    member_since: string;
}

export default function Profile({
    profile,
    avatars,
}: {
    profile: ProfileData;
    avatars: string[];
}) {
    const { errors } = usePage<SharedProps>().props as SharedProps & {
        errors: Record<string, string | undefined>;
    };

    const [avatar, setAvatar] = useState(profile.avatar ?? avatars[0]);

    // Only offer avatars the server accepts (keys from config/xplora.php).
    const choices = useMemo(() => {
        const allowed = avatarChoices.filter((choice) => avatars.includes(choice.key));
        return allowed.length > 0 ? allowed : avatarChoices;
    }, [avatars]);

    const profileForm = useForm({
        display_name: profile.display_name ?? '',
        email: profile.email ?? '',
        grade_level: profile.grade_level ?? '',
    });

    const usernameForm = useForm({
        username: profile.username,
        current_password: '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const pickAvatar = (value: string) => {
        setAvatar(value);
        router.patch(
            '/profile',
            { avatar: value },
            { preserveScroll: true, preserveState: true },
        );
    };

    const roleTone =
        profile.role === 'student'
            ? 'bg-primary-light text-primary-dark'
            : 'bg-accent/25 text-[#8a6d00]';

    return (
        <StudentLayout>
            <div className="mb-6">
                <h1 className="text-2xl font-bold text-ink sm:text-3xl">Account settings</h1>
                <p className="mt-1 text-sm text-muted">Profile, username and password — the essentials.</p>
            </div>

            {/* Identity header, social-app style */}
            <Card className="mb-6 flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                <Avatar
                    avatar={avatar}
                    name={profile.display_name || profile.username}
                    size="xl"
                    className="shadow-soft"
                />
                {/* w-full: the card is items-start on mobile, so without it a long
                    (100-char) display name sizes the column and overflows. */}
                <div className="w-full min-w-0 flex-1">
                    <h2 className="truncate text-xl font-bold text-ink">
                        {profile.display_name || profile.username}
                    </h2>
                    <p className="truncate text-sm text-muted">@{profile.username}</p>
                    <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        <span className={cn('rounded-full px-3 py-1 font-bold', roleTone)}>
                            {profile.role_label}
                        </span>
                        <span className="text-muted">Joined {profile.member_since}</span>
                    </div>
                </div>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-4 py-2 text-sm font-semibold text-muted hover:border-primary hover:text-primary-dark"
                >
                    <SignOut size={16} aria-hidden="true" />
                    Sign out
                </Link>
            </Card>

            <div className="grid gap-6 lg:grid-cols-2">
                {/* Avatar picker */}
                <Card>
                    <CardTitle>Profile photo</CardTitle>
                    <p className="mt-1 text-sm text-muted">Pick an avatar — it shows across Xplora.</p>
                    <div className="mt-4 grid grid-cols-4 gap-3 sm:grid-cols-6 lg:grid-cols-8">
                        {choices.map((choice) => (
                            <button
                                key={choice.key}
                                type="button"
                                onClick={() => pickAvatar(choice.key)}
                                aria-label={`Choose ${choice.label} avatar`}
                                aria-pressed={avatar === choice.key}
                                className={cn(
                                    'flex aspect-square items-center justify-center rounded-2xl border-2 transition hover:-translate-y-0.5',
                                    avatar === choice.key
                                        ? 'border-primary bg-primary-light shadow-soft'
                                        : 'border-line bg-white',
                                )}
                            >
                                <Avatar avatar={choice.key} name={choice.label} size="lg" />
                            </button>
                        ))}
                    </div>
                    {errors.avatar && (
                        <p role="alert" className="mt-3 text-sm font-medium text-red-600">
                            {errors.avatar}
                        </p>
                    )}
                </Card>

                {/* Profile information */}
                <Card>
                    <CardTitle>Profile information</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            profileForm.patch('/profile', { preserveScroll: true });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Display name"
                            name="display_name"
                            value={profileForm.data.display_name}
                            onChange={(event) => profileForm.setData('display_name', event.target.value)}
                            error={profileForm.errors.display_name}
                        />
                        <Input
                            label="Email"
                            name="email"
                            type="email"
                            autoComplete="email"
                            hint="Optional — used only to recover your password."
                            value={profileForm.data.email}
                            onChange={(event) => profileForm.setData('email', event.target.value)}
                            error={profileForm.errors.email}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input
                                label="Grade level"
                                name="grade_level"
                                value={profileForm.data.grade_level}
                                onChange={(event) => profileForm.setData('grade_level', event.target.value)}
                                error={profileForm.errors.grade_level}
                            />
                            <div>
                                <span className="mb-1.5 block text-sm font-semibold text-ink">
                                    Section
                                </span>
                                <div
                                    aria-live="polite"
                                    className="flex min-h-11 items-center rounded-2xl border border-line bg-canvas px-4 text-sm font-semibold text-ink"
                                >
                                    {profile.section || 'Not assigned yet'}
                                </div>
                                <p className="mt-1.5 text-xs leading-relaxed text-muted">
                                    Sections are assigned by your administrator — ask them if this needs
                                    changing.
                                </p>
                            </div>
                        </div>
                        <Button type="submit" loading={profileForm.processing}>
                            Save profile
                        </Button>
                    </form>
                </Card>

                {/* Username */}
                <Card>
                    <CardTitle>Username</CardTitle>
                    <p className="mt-1 text-sm text-muted">
                        Your @username is how you sign in. Enter your password to confirm the change.
                    </p>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            usernameForm.patch('/profile/username', {
                                preserveScroll: true,
                                onSuccess: () => usernameForm.reset('current_password'),
                            });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Username"
                            name="username"
                            autoComplete="username"
                            value={usernameForm.data.username}
                            onChange={(event) => usernameForm.setData('username', event.target.value)}
                            error={usernameForm.errors.username}
                        />
                        <Input
                            label="Current password"
                            name="current_password"
                            type="password"
                            autoComplete="current-password"
                            value={usernameForm.data.current_password}
                            onChange={(event) => usernameForm.setData('current_password', event.target.value)}
                            error={usernameForm.errors.current_password}
                        />
                        <Button type="submit" variant="secondary" loading={usernameForm.processing}>
                            Update username
                        </Button>
                    </form>
                </Card>

                {/* Password */}
                <Card>
                    <CardTitle>Change password</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            passwordForm.patch('/profile/password', {
                                preserveScroll: true,
                                onSuccess: () => passwordForm.reset(),
                            });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Current password"
                            name="current_password"
                            type="password"
                            autoComplete="current-password"
                            value={passwordForm.data.current_password}
                            onChange={(event) => passwordForm.setData('current_password', event.target.value)}
                            error={passwordForm.errors.current_password}
                        />
                        <Input
                            label="New password"
                            name="password"
                            type="password"
                            autoComplete="new-password"
                            hint="At least 8 characters."
                            value={passwordForm.data.password}
                            onChange={(event) => passwordForm.setData('password', event.target.value)}
                            error={passwordForm.errors.password}
                        />
                        <Input
                            label="Confirm new password"
                            name="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={passwordForm.data.password_confirmation}
                            onChange={(event) =>
                                passwordForm.setData('password_confirmation', event.target.value)
                            }
                            error={passwordForm.errors.password_confirmation}
                        />
                        <Button type="submit" variant="secondary" loading={passwordForm.processing}>
                            Update password
                        </Button>
                    </form>
                </Card>
            </div>
        </StudentLayout>
    );
}
