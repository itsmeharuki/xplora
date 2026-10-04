import { usePage } from '@inertiajs/react';
import PublicHeader from '@/components/PublicHeader';
import SiteFooter from '@/components/SiteFooter';
import Flash from '@/components/ui/Flash';
import type { ReactNode } from 'react';
import Logo from '@/components/Logo';

/**
 * Cardless authentication shell: same header (centered nav) and footer
 * as every other public page — logo left, form centered below.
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
        <div className="grid-paper flex min-h-screen flex-col">
            <PublicHeader />

            {/* Full-viewport form section: header + form fill the first
                screen exactly, so the footer starts below the fold.
                Bottom padding is ~7vh larger than top, which nudges the
                centered form up by ~3.5% of the viewport. */}
            <main className="flex min-h-[calc(100dvh-4.5rem)] flex-1 items-center justify-center px-5 pt-10 pb-[calc(2.5rem+7vh)] sm:px-8">
                {/* Keyed by URL so login ⇄ register navigation replays
                    the enter transition instead of snapping in place. */}
                <div key={url} className="page-enter mx-auto w-full max-w-md">
                    <div className="mb-6">
                        <Flash />
                    </div>

                    <div className="flex justify-center">
                        <Logo />
                    </div>

                    <h1 className="mt-6 text-center text-3xl font-bold leading-tight tracking-tight text-ink sm:text-4xl">
                        {title}
                    </h1>
                    <p className="mx-auto mt-3 max-w-sm text-center text-base leading-relaxed text-muted">
                        {subtitle}
                    </p>

                    <div className="mt-8">{children}</div>
                </div>
            </main>

            {footer ?? <SiteFooter />}
        </div>
    );
}
