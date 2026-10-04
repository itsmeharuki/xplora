import { Link } from '@inertiajs/react';

export function Logo({ className = '' }: { className?: string }) {
    return (
        <Link href="/" aria-label="Xplora home" className="shrink-0">
            <div className={`flex items-center gap-2.5 ${className}`}>
                <img
                    src="/mascot.jpg"
                    alt=""
                    aria-hidden="true"
                    width={40}
                    height={40}
                    className="h-10 w-10 rounded-xl border border-line bg-white shadow-soft"
                />
                <span className="text-lg font-bold tracking-tight text-primary-dark">
                    Xplora
                </span>
            </div>
        </Link>
    );
}

export default Logo;
