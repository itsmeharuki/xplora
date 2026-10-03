import { Link } from '@inertiajs/react';
import AccountNav from '@/components/AccountNav';
import Flash from '@/components/ui/Flash';
import type { ReactNode } from 'react';

export function Logo({ className = '' }: { className?: string }) {
    return (
        <Link href="/" className={`flex items-center gap-2.5 font-semibold text-primary-dark ${className}`}>
            <img
                src="/mascot.jpg"
                alt=""
                aria-hidden="true"
                width={40}
                height={40}
                className="h-10 w-10 object-cover shadow-soft"
            />
            <span className="text-lg tracking-tight">Xplora</span>
        </Link>
    );
}

export default function GuestLayout({ children }: { children: ReactNode }) {
    return (
        <div className="grid-paper min-h-screen">
            <header className="sticky top-0 z-40 border-b border-line/60 bg-canvas/90 backdrop-blur-md">
                <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
                    <Logo />
                    <AccountNav />
                </div>
            </header>

            <main>
                <div className="mx-auto max-w-6xl px-4 pt-4 sm:px-6">
                    <Flash />
                </div>
                {children}
            </main>

            <footer className="mx-auto max-w-6xl px-4 py-10 text-center text-sm text-muted sm:px-6">
                <p>Xplora — mathematics, made explorable.</p>
            </footer>
        </div>
    );
}
