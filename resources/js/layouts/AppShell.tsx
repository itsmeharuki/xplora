import { Link, usePage } from '@inertiajs/react';
import type { IconProps } from '@phosphor-icons/react';
import { SignOut } from '@phosphor-icons/react';
import type { ComponentType, ReactNode } from 'react';
import Avatar from '@/components/ui/Avatar';
import Flash from '@/components/ui/Flash';
import WhiteboardDoodles from '@/components/WhiteboardDoodles';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';
import { Logo } from './GuestLayout';

export interface NavItem {
    href: string;
    label: string;
    icon: ComponentType<IconProps>;
    exact?: boolean;
}

function isActive(pathname: string, item: NavItem): boolean {
    if (item.exact) return pathname === item.href;

    return pathname === item.href || pathname.startsWith(`${item.href}/`);
}

function navLinkClass(active: boolean): string {
    return cn(
        'group flex min-h-11 items-center gap-3 rounded-xl border px-3 py-2.5 text-sm font-medium transition',
        active ? 'border-primary-dark/20 bg-primary-light text-primary-dark shadow-card' : 'border-transparent text-muted hover:bg-canvas hover:text-primary-dark',
    );
}

/**
 * E-learning shell: fixed sidebar on desktop, top bar plus bottom/tab
 * navigation on mobile. Shared by the student and administration layouts
 * so every role gets the same navigation model.
 */
export default function AppShell({
    nav,
    badge,
    children,
}: {
    nav: NavItem[];
    badge?: string;
    children: ReactNode;
}) {
    const page = usePage<SharedProps>();
    const user = page.props.auth.user;
    const url = page.url;

    // A bottom bar stays comfortable up to six short items (the student nav
    // has exactly six). Longer navigation — e.g. administration with Users
    // and Settings — falls back to the scrollable tab row.
    const useBottomBar = nav.length <= 6;

    return (
        <div className="cartoon-workspace whiteboard-surface relative isolate min-h-screen lg:pl-64">
            <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-20 h-[760px] overflow-hidden lg:left-64 lg:top-0">
                <WhiteboardDoodles className="workspace-doodles" />
            </div>
            {/* Desktop sidebar */}
            <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-line/80 bg-white lg:flex">
                <div className="flex items-center gap-2 px-6 py-7">
                    <Logo />
                    {badge && (
                        <span className="ml-auto rounded-full border border-accent/30 bg-accent/15 px-2.5 py-1 text-[10px] font-semibold text-[#8a6d00]">
                            {badge}
                        </span>
                    )}
                </div>

                <nav aria-label="Primary" className="flex-1 space-y-1.5 overflow-y-auto px-4">
                    {nav.map((item) => {
                        const active = isActive(url, item);
                        const Icon = item.icon;

                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={navLinkClass(active)}
                            >
                                <Icon aria-hidden="true" size={22} weight={active ? 'fill' : 'duotone'} className="nav-sticker" />
                                {item.label}
                            </Link>
                        );
                    })}
                </nav>

                <div className="space-y-3 border-t border-line p-3">
                    <div className="flex items-center gap-3 rounded-2xl bg-canvas p-3">
                        <Link
                            href="/profile"
                            className="flex min-w-0 flex-1 items-center gap-3 text-left"
                        >
                            <Avatar
                                avatar={user?.avatar}
                                name={user?.display_name || user?.username}
                                size="md"
                            />
                            <span className="min-w-0">
                                <span className="block truncate text-sm font-bold text-ink">
                                    {user?.display_name || user?.username}
                                </span>
                                <span className="block truncate text-xs text-muted">
                                    @{user?.username}
                                </span>
                            </span>
                        </Link>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            aria-label="Sign out"
                            title="Sign out"
                            className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-line bg-white text-muted transition hover:border-primary hover:text-primary-dark"
                        >
                            <SignOut aria-hidden="true" size={18} />
                        </Link>
                    </div>
                </div>
            </aside>

            {/* Mobile / tablet top bar */}
            <header className="sticky top-0 z-30 border-b border-line/70 bg-white/95 backdrop-blur lg:hidden">
                <div className="flex items-center justify-between px-4 py-3">
                    <Logo />
                    <div className="flex items-center gap-2">
                        {badge && (
                            <span className="rounded-full bg-accent/25 px-2.5 py-1 text-[10px] font-bold text-[#8a6d00]">
                                {badge}
                            </span>
                        )}
                        <Link
                            href="/profile"
                            aria-label="Profile settings"
                            className="flex h-11 w-11 items-center justify-center rounded-full"
                        >
                            <Avatar
                                avatar={user?.avatar}
                                name={user?.display_name || user?.username}
                                size="sm"
                            />
                        </Link>
                    </div>
                </div>

                {/* Scrollable tab row for longer navs (e.g. administration) */}
                {!useBottomBar && (
                    <nav aria-label="Primary" className="overflow-x-auto border-t border-line/70">
                        <ul className="flex gap-1 px-3 py-2">
                            {nav.map((item) => {
                                const active = isActive(url, item);
                                const Icon = item.icon;

                                return (
                                    <li key={item.href}>
                                        <Link
                                            href={item.href}
                                            aria-current={active ? 'page' : undefined}
                                            className={cn(
                                                'group flex min-h-11 items-center gap-2 whitespace-nowrap rounded-xl px-3.5 py-2 text-sm font-medium transition',
                                                active
                                                    ? 'bg-primary-light text-primary-dark'
                                                    : 'text-muted hover:bg-primary-light/60',
                                            )}
                                        >
                                            <Icon
                                                aria-hidden="true"
                                                size={18}
                                                weight={active ? 'fill' : 'duotone'}
                                                className="nav-sticker"
                                            />
                                            {item.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                )}
            </header>

            <div
                className={cn(
                    'relative z-10 mx-auto w-full max-w-5xl px-4 pb-28 pt-7 sm:px-6 lg:pb-16 lg:pt-10',
                    !useBottomBar && 'lg:max-w-6xl',
                )}
            >
                <div className="mb-5">
                    <Flash />
                </div>
                {/* Keyed by URL so every navigation replays the enter transition. */}
                <main key={url} className="page-enter">
                    {children}
                </main>
            </div>

            {/* Mobile bottom bar (short navs only) */}
            {useBottomBar && (
                <nav
                    aria-label="Primary mobile"
                    className="fixed inset-x-0 bottom-0 z-40 border-t border-line/80 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
                >
                    <ul className="mx-auto flex max-w-lg">
                        {nav.map((item) => {
                            const active = isActive(url, item);
                            const Icon = item.icon;

                            return (
                                <li key={item.href} className="flex-1">
                                    <Link
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'group flex min-h-16 min-w-0 flex-col items-center justify-center gap-1 px-0.5 text-[10px] font-medium transition',
                                            active ? 'bg-primary-light/30 text-primary-dark' : 'text-muted hover:bg-canvas',
                                        )}
                                    >
                                        <Icon
                                            aria-hidden="true"
                                            size={22}
                                            weight={active ? 'fill' : 'duotone'}
                                            className="nav-sticker shrink-0"
                                        />
                                        <span className="w-full truncate text-center leading-tight">
                                            {item.label}
                                        </span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
            )}
        </div>
    );
}
