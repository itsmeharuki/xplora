import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface ProgressRingProps {
    value: number;
    size?: number;
    stroke?: number;
    label: string;
    className?: string;
    trackClassName?: string;
    barClassName?: string;
    children?: ReactNode;
}

/**
 * Circular progress indicator. The arc animates from empty to `value` after
 * mount so progress feels earned rather than simply appearing. Users who ask
 * for reduced motion get the final value immediately.
 */
export default function ProgressRing({
    value,
    size = 96,
    stroke = 9,
    label,
    className,
    trackClassName,
    barClassName,
    children,
}: ProgressRingProps) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));
    const radius = (size - stroke) / 2;
    const circumference = 2 * Math.PI * radius;
    const [progress, setProgress] = useState(0);

    useEffect(() => {
        const reduceMotion =
            typeof window !== 'undefined' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduceMotion) {
            setProgress(clamped);

            return undefined;
        }

        const frame = requestAnimationFrame(() => setProgress(clamped));

        return () => cancelAnimationFrame(frame);
    }, [clamped]);

    const offset = circumference - (progress / 100) * circumference;

    return (
        <div
            role="progressbar"
            aria-valuenow={clamped}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-label={label}
            className={cn('relative inline-flex shrink-0 items-center justify-center', className)}
            style={{ width: size, height: size }}
        >
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} className="-rotate-90">
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={radius}
                    fill="none"
                    strokeWidth={stroke}
                    className={cn('stroke-white/25', trackClassName)}
                />
                <circle
                    cx={size / 2}
                    cy={size / 2}
                    r={radius}
                    fill="none"
                    strokeWidth={stroke}
                    strokeLinecap="round"
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    className={cn(
                        'stroke-white transition-[stroke-dashoffset] duration-700 ease-out',
                        barClassName,
                    )}
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                {children}
            </div>
        </div>
    );
}
