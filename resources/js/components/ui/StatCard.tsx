import { Link } from '@inertiajs/react';
import type { IconProps } from '@phosphor-icons/react';
import type { ComponentType, ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Tone = 'primary' | 'accent' | 'neutral' | 'danger';

const tones: Record<Tone, { icon: string; value: string }> = {
    primary: { icon: 'bg-primary-light text-primary-dark', value: 'text-primary-dark' },
    accent: { icon: 'bg-accent/25 text-[#8a6d00]', value: 'text-[#8a6d00]' },
    neutral: { icon: 'bg-gray-100 text-muted', value: 'text-ink' },
    danger: { icon: 'bg-red-50 text-red-600', value: 'text-red-600' },
};

interface StatCardProps {
    icon: ComponentType<IconProps>;
    value: ReactNode;
    label: string;
    hint?: ReactNode;
    tone?: Tone;
    href?: string;
    className?: string;
}

/**
 * Compact metric tile: icon chip, big value, caption and an optional hint.
 * Renders as a link when `href` is supplied, with a subtle lift on hover.
 */
export default function StatCard({
    icon: Icon,
    value,
    label,
    hint,
    tone = 'primary',
    href,
    className,
}: StatCardProps) {
    const body = (
        <>
            <span
                className={cn(
                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl transition-transform duration-300 group-hover:scale-105',
                    tones[tone].icon,
                )}
            >
                <Icon size={22} weight="bold" aria-hidden="true" />
            </span>
            <span className="min-w-0">
                <span className={cn('block text-xl font-bold leading-tight', tones[tone].value)}>
                    {value}
                </span>
                <span className="block truncate text-xs font-semibold text-muted">{label}</span>
                {hint && <span className="mt-0.5 block truncate text-xs text-muted/90">{hint}</span>}
            </span>
        </>
    );

    const classes = cn(
        'group flex items-center gap-3 rounded-3xl border border-line bg-white p-4 shadow-card transition',
        href && 'hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-soft',
        className,
    );

    if (href) {
        return (
            <Link href={href} className={classes}>
                {body}
            </Link>
        );
    }

    return <div className={classes}>{body}</div>;
}
