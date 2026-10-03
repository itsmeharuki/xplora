import { usePage } from '@inertiajs/react';
import { ChartLineUp, Compass, House, Shield, User } from '@phosphor-icons/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types';
import AppShell, { type NavItem } from './AppShell';

const navItems: NavItem[] = [
    { href: '/dashboard', label: 'Home', icon: House, exact: true },
    { href: '/learn', label: 'Learn', icon: Compass },
    { href: '/progress', label: 'Progress', icon: ChartLineUp },
    { href: '/profile', label: 'Profile', icon: User },
];

export default function StudentLayout({ children }: { children: ReactNode }) {
    const user = usePage<SharedProps>().props.auth.user;

    const nav: NavItem[] = user?.can_manage_content
        ? [...navItems, { href: '/admin', label: 'Admin', icon: Shield }]
        : navItems;

    return <AppShell nav={nav}>{children}</AppShell>;
}
