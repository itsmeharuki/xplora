import { Link } from '@inertiajs/react';
import AccountNav from '@/components/AccountNav';
import Flash from '@/components/ui/Flash';
import type { ReactNode } from 'react';

/**
 * Simple, cardless authentication shell: homepage-style navbar, centered
 * form — clean and distraction-free.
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
    return (
        <div className="grid-paper flex min-h-screen flex-col">
            <header className="relative z-40 mx-auto flex w-full max-w-6xl items-center justify-between px-5 py-5 sm:px-8">
                <Link href="/" aria-label="Xplora home">
                    <img
                        src="/mascot.jpg"
                        alt=""
                        aria-hidden="true"
                        width={40}
                        height={40}
                        className="h-10 w-10 object-cover shadow-soft"
                    />
                </Link>
                <AccountNav />
            </header>

            <main className="flex flex-1 items-start justify-center px-5 pb-12 pt-[calc(1.5rem+3vh)] sm:px-8">
                <div className="page-enter mx-auto w-full max-w-md">
                    <div className="mb-6">
                        <Flash />
                    </div>

                    <div className="flex justify-center">
                        <Link href="/" aria-label="Xplora home">
                            <img
                                src="/mascot.jpg"
                                alt=""
                                aria-hidden="true"
                                width={64}
                                height={64}
                                className="h-16 w-16 object-cover shadow-soft"
                            />
                        </Link>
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

            {footer && <footer className="px-5 pb-8 text-center sm:px-8">{footer}</footer>}
        </div>
    );
}
