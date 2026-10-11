import { Link } from '@inertiajs/react';
import { List, X } from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';

const pageLinks = [
    { href: '/', label: 'Home' },
    { href: '/about', label: 'About' },
    { href: '/contact', label: 'Contact' },
] as const;

/**
 * Sign in / Get started actions — pills on desktop, an expandable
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
        const desktop = window.matchMedia('(min-width: 640px)');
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
        <div className="relative">
            {/* Desktop: pill buttons */}
            <nav aria-label="Account" className="hidden items-center gap-2 sm:flex">
                <Link
                    href="/login"
                    className="rounded-full px-4 py-2 text-sm font-semibold text-primary-dark hover:bg-primary-light"
                >
                    Sign in
                </Link>
                <Link
                    href="/register"
                    className="rounded-full bg-primary-dark px-4 py-2 text-sm font-semibold text-white shadow-soft hover:bg-primary-dark/90"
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
                className="flex h-11 w-11 items-center justify-center rounded-2xl border border-line bg-white text-ink shadow-sm sm:hidden"
            >
                {open ? <X size={22} aria-hidden="true" /> : <List size={22} aria-hidden="true" />}
            </button>

            {open && (
                <>
                    {createPortal(
                        <div
                            aria-hidden="true"
                            // PublicHeader is z-40; keep its menu and toggle above the backdrop.
                            className="fixed inset-0 z-30 bg-black/20 sm:hidden"
                            onClick={() => setOpen(false)}
                        />,
                        document.body,
                    )}
                    <div className="absolute right-0 top-full z-50 mt-2 max-h-[calc(100dvh-6rem)] w-56 overflow-y-auto overscroll-contain rounded-3xl border border-line bg-white p-3 shadow-card sm:hidden">
                        {pageLinks.map((link) => (
                            <Link
                                key={link.href}
                                href={link.href}
                                onClick={() => setOpen(false)}
                                className="block rounded-2xl px-4 py-3 text-sm font-semibold text-primary-dark hover:bg-primary-light"
                            >
                                {link.label}
                            </Link>
                        ))}
                        <span aria-hidden="true" className="my-1 block border-t border-line" />
                        <Link
                            href="/login"
                            onClick={() => setOpen(false)}
                            className="block rounded-2xl px-4 py-3 text-sm font-semibold text-primary-dark hover:bg-primary-light"
                        >
                            Sign in
                        </Link>
                        <Link
                            href="/register"
                            onClick={() => setOpen(false)}
                            className="mt-1 block rounded-2xl bg-primary-dark px-4 py-3 text-sm font-semibold text-white shadow-soft hover:bg-primary-dark/90"
                        >
                            Get started
                        </Link>
                    </div>
                </>
            )}
        </div>
    );
}
