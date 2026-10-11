import { Link } from '@inertiajs/react';

export function Logo({ className = '' }: { className?: string }) {
    return (
        <Link href="/" aria-label="Xplora home" className="group shrink-0 rounded-xl">
            <div className={`flex items-center gap-2.5 ${className}`}>
                <img
                    src="/mascot.jpg"
                    alt=""
                    aria-hidden="true"
                    width={40}
                    height={40}
                    className="mascot-mark h-10 w-10 rounded-xl border border-primary-dark/20 bg-white object-cover shadow-card group-hover:border-primary-dark/40"
                />
                <span className="font-sans text-xl font-bold tracking-tight text-primary-dark">
                    Xplora
                </span>
            </div>
        </Link>
    );
}

export default Logo;
