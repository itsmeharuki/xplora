import { Link } from '@inertiajs/react';

const columns = [
    {
        heading: 'Explore',
        links: [
            { href: '/', label: 'Home' },
            { href: '/about', label: 'About' },
            { href: '/contact', label: 'Contact' },
        ],
    },
    {
        heading: 'Account',
        links: [
            { href: '/login', label: 'Sign in' },
            { href: '/register', label: 'Get started' },
            { href: '/forgot-password', label: 'Forgot password' },
        ],
    },
    {
        heading: 'Support',
        links: [
            { href: '/contact', label: 'Contact us' },
            { href: 'mailto:platform@xplora.test', label: 'Email the team', external: true },
            { href: '/about', label: 'How Xplora works' },
        ],
    },
] as const;

/**
 * The standard Xplora footer — brand + link columns + copyright bar.
 * Rendered by every public layout (guest and auth), so pages must not
 * render their own footer inside GuestLayout.
 */
export default function SiteFooter() {
    return (
        <footer className="border-t border-line/70 bg-white/90">
            <div className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
                <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="lg:col-span-1">
                        <h2 className="text-xl font-normal text-primary-dark">A little practice, every day.</h2>
                        <p className="mt-4 max-w-xs text-sm leading-relaxed text-muted">
                            Mathematics, made explorable — short lessons, mini-games and visible
                            progress for every student.
                        </p>
                    </div>

                    {/* Link columns */}
                    {columns.map((column) => (
                        <nav key={column.heading} aria-label={column.heading}>
                            <h2 className="font-sans text-[11px] font-semibold uppercase tracking-[0.14em] text-ink">
                                {column.heading}
                            </h2>
                            <ul className="mt-4 space-y-2.5">
                                {column.links.map((link) => (
                                    <li key={`${column.heading}-${link.label}`}>
                                        {'external' in link && link.external ? (
                                            <a
                                                href={link.href}
                                                className="text-sm text-muted transition hover:text-primary-dark"
                                            >
                                                {link.label}
                                            </a>
                                        ) : (
                                            <Link
                                                href={link.href}
                                                className="text-sm text-muted transition hover:text-primary-dark"
                                            >
                                                {link.label}
                                            </Link>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </nav>
                    ))}
                </div>

                {/* Copyright bar */}
                <div className="mt-10 flex flex-col items-center justify-between gap-3 border-t border-line pt-6 text-sm text-muted sm:flex-row">
                    <p>
                        © {new Date().getFullYear()} Xplora. All rights reserved.
                    </p>
                    <p className="text-muted/80">Instagram · Twitter · Email</p>
                </div>
            </div>
        </footer>
    );
}
