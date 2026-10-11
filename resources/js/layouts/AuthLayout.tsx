import { usePage } from '@inertiajs/react';
import PublicHeader from '@/components/PublicHeader';
import SiteFooter from '@/components/SiteFooter';
import Flash from '@/components/ui/Flash';
import WhiteboardDoodles from '@/components/WhiteboardDoodles';
import type { ReactNode } from 'react';

/**
 * Authentication forms sit directly on the page with the shared public header and footer.
 */
export default function AuthLayout({
    title,
    subtitle,
    footer,
    children,
}: {
    title: ReactNode;
    subtitle: string;
    footer?: ReactNode;
    children: ReactNode;
}) {
    const url = usePage().url;

    return (
        <div className="whiteboard-surface flex min-h-screen flex-col">
            <PublicHeader />

            {/* Full-viewport form section: header + form fill the first
                screen exactly, so the footer starts below the fold.
                Bottom padding is ~7vh larger than top, which nudges the
                centered form up by ~3.5% of the viewport. */}
            <main className="relative isolate flex min-h-[calc(100dvh-4.5rem)] flex-1 items-center justify-center overflow-hidden px-5 pt-10 pb-[calc(2.5rem+7vh)] sm:px-8">
                <WhiteboardDoodles className="auth-doodles" />
                {/* Keyed by URL so login ⇄ register navigation replays
                    the enter transition instead of snapping in place. */}
                <div key={url} className="page-enter relative z-10 mx-auto w-full max-w-md">
                    <div className="mb-6">
                        <Flash />
                    </div>

                    <h1 className="text-center text-3xl font-normal leading-tight text-ink sm:text-4xl">
                        {title}
                    </h1>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 160 12" className="mx-auto mt-3 h-3 w-36 overflow-visible text-accent">
                        <path className="doodle-line" d="M4 7q35-6 75-2t77 0" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" />
                    </svg>
                    <p className="mx-auto mt-3 max-w-sm text-center text-sm leading-relaxed text-muted">
                        {subtitle}
                    </p>

                    <div className="auth-form-stage mt-8">{children}</div>
                </div>
            </main>

            {footer ?? <SiteFooter />}
        </div>
    );
}
