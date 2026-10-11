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
                    'stat-sticker flex h-11 w-11 shrink-0 items-center justify-center border-2 border-current/25 shadow-card',
                    tones[tone].icon,
                )}
            >
                <Icon size={22} aria-hidden="true" />
            </span>
            <span className="min-w-0 w-full sm:w-auto">
                <span className={cn('stat-figure block font-sans text-2xl font-bold leading-tight tracking-tight tabular-nums', tones[tone].value)}>
                    {value}
                </span>
                <span className="mt-1 block text-xs font-medium leading-relaxed text-muted">{label}</span>
                {hint && <span className="mt-0.5 block text-xs leading-relaxed text-muted/90">{hint}</span>}
            </span>
        </>
    );

    const classes = cn(
        'playful-card paper-tape group flex flex-col items-start gap-3.5 p-4 sm:flex-row sm:items-center sm:p-5',
        href && 'hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-soft',
        className,
    );

    if (href) {
        if (href.startsWith('#')) {
            return <a href={href} className={classes}>{body}</a>;
        }

        return (
            <Link href={href} className={classes}>
                {body}
            </Link>
        );
    }

    return <div className={classes}>{body}</div>;
}
