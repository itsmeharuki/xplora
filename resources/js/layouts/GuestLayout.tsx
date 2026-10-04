import { usePage } from '@inertiajs/react';
import PublicHeader from '@/components/PublicHeader';
import SiteFooter from '@/components/SiteFooter';
import Flash from '@/components/ui/Flash';
import type { ReactNode } from 'react';

// Re-exported for the authenticated shell (AppShell) and older imports.
export { Logo } from '@/components/Logo';

export default function GuestLayout({ children }: { children: ReactNode }) {
    const url = usePage().url;

    return (
        <div className="grid-paper min-h-screen flex flex-col">
            <PublicHeader />

            <main className="flex-1">
                <div className="mx-auto w-full max-w-6xl px-4 pt-4 sm:px-6">
                    <Flash />
                </div>
                {/* Keyed by URL so every navigation remounts the page and
                    replays the enter transition. */}
                <div key={url} className="page-enter">
                    {children}
                </div>
            </main>

            <SiteFooter />
        </div>
    );
}
