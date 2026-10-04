import { Link, usePage } from '@inertiajs/react';
import AccountNav from '@/components/AccountNav';
import Logo from '@/components/Logo';
import { cn } from '@/lib/utils';

const links = [
    { href: '/', label: 'Home' },
    { href: '/about', label: 'About' },
    { href: '/contact', label: 'Contact' },
] as const;

function isActive(url: string, href: string): boolean {
    return href === '/' ? url === '/' : url === href || url.startsWith(`${href}/`);
}

/**
 * Public shell header: logo left, primary links dead-center, account
 * actions right. Used by every guest-facing layout so the navbar never
 * drifts between pages.
 */
export default function PublicHeader() {
    const url = usePage().url;

    return (
        <header className="sticky top-0 z-40 border-b border-line/60 bg-canvas/90 backdrop-blur-md">
            <div className="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-4 sm:px-6 md:grid md:grid-cols-[1fr_auto_1fr]">
                <Logo />

                {/* Centered primary nav (desktop) */}
                <nav aria-label="Primary" className="hidden items-center gap-1 md:flex md:justify-center">
                    {links.map((link) => {
                        const active = isActive(url, link.href);

                        return (
                            <Link
                                key={link.href}
                                href={link.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'rounded-full px-4 py-2 text-sm font-semibold transition',
                                    active
                                        ? 'bg-primary-light text-primary-dark'
                                        : 'text-primary-dark hover:bg-primary-light',
                                )}
                            >
                                {link.label}
                            </Link>
                        );
                    })}
                </nav>

                {/* Account actions (right) */}
                <div className="flex items-center justify-end">
                    <AccountNav />
                </div>
            </div>
        </header>
    );
}
