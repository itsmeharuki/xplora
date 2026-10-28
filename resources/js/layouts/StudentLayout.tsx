import { usePage } from '@inertiajs/react';
import { ChartLineUp, Compass, EnvelopeSimple, House, Info, User } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types';
import AdminLayout from './AdminLayout';
import AppShell, { type NavItem } from './AppShell';
import TeacherLayout from './TeacherLayout';

const navItems: NavItem[] = [
    { href: '/dashboard', label: 'Home', icon: House, exact: true },
    { href: '/learn', label: 'Lessons', icon: Compass },
    { href: '/progress', label: 'Progress', icon: ChartLineUp },
    { href: '/profile', label: 'Profile', icon: User },
    { href: '/about', label: 'About', icon: Info },
    { href: '/contact', label: 'Help', icon: EnvelopeSimple },
];

/**
 * The student shell. Staff accounts that open a shared page — the profile,
 * a submission result, a content preview under /learn — keep their own
 * navigation instead: administrators and teachers have no learning sidebar,
 * and About/Contact are public pages that do not belong in a staff chrome.
 */
export default function StudentLayout({ children, wide = false }: { children: ReactNode; wide?: boolean }) {
    const user = usePage<SharedProps>().props.auth.user;

    if (user && !user.can_take_quizzes) {
        return user.can_manage_content ? (
            <AdminLayout>{children}</AdminLayout>
        ) : (
            <TeacherLayout>{children}</TeacherLayout>
        );
    }

    return <AppShell nav={navItems} wide={wide}>{children}</AppShell>;
}
