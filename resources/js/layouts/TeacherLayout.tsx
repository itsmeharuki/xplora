import { ChartLineUp, User } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import AppShell, { type NavItem } from './AppShell';

const nav: NavItem[] = [
    { href: '/teacher', label: 'My students', icon: ChartLineUp, exact: true },
    { href: '/profile', label: 'Profile', icon: User },
];

/**
 * Teachers review the classes assigned to them. They deliberately get a much
 * smaller navigation than administrators: no terms, topics or assessments,
 * because authoring content stays with the administration team.
 */
export default function TeacherLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell nav={nav} badge="Teacher">
            {children}
        </AppShell>
    );
}
