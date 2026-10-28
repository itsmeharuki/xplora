import { ChartLineUp, User } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import AppShell, { type NavItem } from './AppShell';

const nav: NavItem[] = [
    { href: '/teacher', label: 'Dashboard', icon: ChartLineUp, exact: true },
    { href: '/profile', label: 'Profile', icon: User },
];

/**
 * Teachers review the classes assigned to them. They deliberately get a much
 * smaller navigation than administrators. Final exams are prepared from the
 * dashboard whenever a teacher chooses to prepare them.
 */
export default function TeacherLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell nav={nav} badge="Teacher">
            {children}
        </AppShell>
    );
}
