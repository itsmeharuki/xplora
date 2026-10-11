import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type Tone = 'primary' | 'accent' | 'danger';

const tones: Record<Tone, string> = {
    primary: 'bg-primary',
    accent: 'bg-accent',
    danger: 'bg-red-500',
};

export default function ProgressBar({
    value,
    label,
    showValue = true,
    animated = false,
    tone = 'primary',
    className,
}: {
    value: number;
    label?: string;
    showValue?: boolean;
    /** Grow the bar from 0 on mount instead of starting at the final width. */
    animated?: boolean;
    tone?: Tone;
    className?: string;
}) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));
    const [width, setWidth] = useState(animated ? 0 : clamped);

    useEffect(() => {
        if (!animated) {
            setWidth(clamped);

            return undefined;
        }

        const reduceMotion =
            typeof window !== 'undefined' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduceMotion) {
            setWidth(clamped);

            return undefined;
        }

        const frame = requestAnimationFrame(() => setWidth(clamped));

        return () => cancelAnimationFrame(frame);
    }, [animated, clamped]);

    return (
        <div className={cn('w-full', className)}>
            {(label || showValue) && (
                <div className="mb-1.5 flex items-center justify-between text-sm">
                    {label && <span className="font-medium text-ink">{label}</span>}
                    {showValue && <span className="text-xs font-semibold tabular-nums text-primary-dark">{clamped}%</span>}
                </div>
            )}
            <div
                role="progressbar"
                aria-valuenow={clamped}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-label={label ?? 'Progress'}
                className="h-2 w-full overflow-hidden rounded-full bg-primary-light/70"
            >
                <div
                    className={cn(
                        'h-full rounded-full transition-[width] duration-700 ease-out',
                        tones[tone],
                    )}
                    style={{ width: `${width}%` }}
                />
            </div>
        </div>
    );
}
