import { Link, usePage } from '@inertiajs/react';
import {
    CalendarBlank,
    ChartBar,
    ClipboardText,
    Compass,
    GearSix,
    Notebook,
    SquaresFour,
    UsersThree,
} from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types';
import AppShell, { type NavItem } from './AppShell';

const links: NavItem[] = [
    { href: '/admin', label: 'Overview', icon: SquaresFour, exact: true },
    { href: '/admin/terms', label: 'Terms', icon: CalendarBlank },
    { href: '/admin/topics', label: 'Topics', icon: Notebook },
    { href: '/admin/assessments', label: 'Assessments', icon: ClipboardText },
    { href: '/admin/students', label: 'Students', icon: ChartBar },
];

export default function AdminLayout({ children, title }: { children: ReactNode; title?: string }) {
    const user = usePage<SharedProps>().props.auth.user;

    const nav: NavItem[] = [
        ...links,
        ...(user?.can_manage_system ? [{ href: '/admin/users', label: 'Users', icon: UsersThree }] : []),
        { href: '/profile', label: 'Settings', icon: GearSix },
    ];

    return (
        <AppShell
            nav={nav}
            badge="Admin"
            footerExtra={
                <Link
                    href="/dashboard"
                    className="flex items-center gap-3 rounded-2xl border border-line px-3 py-2.5 text-sm font-semibold text-primary-dark transition hover:border-primary hover:bg-primary-light/50"
                >
                    <Compass aria-hidden="true" size={20} />
                    Back to learning
                </Link>
            }
        >
            {title && <h1 className="mb-4 text-2xl font-bold text-ink">{title}</h1>}
            {children}
        </AppShell>
    );
}
