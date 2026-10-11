import { Link } from '@inertiajs/react';
import { List, X } from '@phosphor-icons/react';
import { useEffect, useState } from 'react';

const pageLinks = [
    { href: '/', label: 'Home' },
    { href: '/about', label: 'About' },
    { href: '/contact', label: 'Contact' },
] as const;

/**
 * Sign in / Get started actions on desktop, an expandable
 * hamburger menu on mobile that also carries the primary page links
 * (the centered nav is desktop-only).
 */
export default function AccountNav() {
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!open) return;

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setOpen(false);
        };
        const desktop = window.matchMedia('(min-width: 768px)');
        const onResize = () => {
            if (desktop.matches) setOpen(false);
        };

        document.addEventListener('keydown', onKey);
        desktop.addEventListener('change', onResize);

        return () => {
            document.removeEventListener('keydown', onKey);
            desktop.removeEventListener('change', onResize);
        };
    }, [open]);

    return (
        <div className="relative z-10">
            {/* Desktop: account actions */}
            <nav aria-label="Account" className="hidden items-center gap-2 md:flex">
                <Link
                    href="/login"
                    className="action-control px-4 text-primary-dark transition hover:bg-primary-light/50"
                >
                    Sign in
                </Link>
                <Link
                    href="/register"
                    className="action-control action-primary px-4"
                >
                    Get started
                </Link>
            </nav>

            {/* Mobile: hamburger toggle */}
            <button
                type="button"
                aria-label={open ? 'Close menu' : 'Open menu'}
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
                className="relative z-10 flex h-11 w-11 items-center justify-center rounded-xl border border-line bg-white text-primary-dark shadow-xs transition hover:border-primary-dark/25 hover:bg-primary-light/50 md:hidden"
            >
                {open ? <X size={22} aria-hidden="true" /> : <List size={22} aria-hidden="true" />}
            </button>

            {open && (
                <>
                    <div
                        aria-hidden="true"
                        className="backdrop-enter fixed inset-0 z-0 bg-black/20 md:hidden"
                        onClick={() => setOpen(false)}
                    />
                    <div className="surface-enter absolute right-0 top-full z-50 mt-3 max-h-[calc(100dvh-6rem)] w-56 overflow-y-auto overscroll-contain rounded-2xl border border-line bg-white p-2 shadow-soft md:hidden">
                        {pageLinks.map((link) => (
                            <Link
                                key={link.href}
                                href={link.href}
                                onClick={() => setOpen(false)}
                                className="block rounded-xl px-4 py-3 text-sm font-medium text-ink transition hover:bg-primary-light/60 hover:text-primary-dark"
                            >
                                {link.label}
                            </Link>
                        ))}
                        <span aria-hidden="true" className="my-1 block border-t border-line" />
                        <Link
                            href="/login"
                            onClick={() => setOpen(false)}
                            className="block rounded-xl px-4 py-3 text-sm font-medium text-ink transition hover:bg-primary-light/60 hover:text-primary-dark"
                        >
                            Sign in
                        </Link>
                        <Link
                            href="/register"
                            onClick={() => setOpen(false)}
                            className="action-control action-primary mt-1 w-full"
                        >
                            Get started
                        </Link>
                    </div>
                </>
            )}
        </div>
    );
}
