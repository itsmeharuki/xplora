import { cn } from '@/lib/utils';

export default function ProgressBar({
    value,
    label,
    showValue = true,
    className,
}: {
    value: number;
    label?: string;
    showValue?: boolean;
    className?: string;
}) {
    const clamped = Math.max(0, Math.min(100, Math.round(value)));

    return (
        <div className={cn('w-full', className)}>
            {(label || showValue) && (
                <div className="mb-1.5 flex items-center justify-between text-sm">
                    {label && <span className="font-medium text-ink">{label}</span>}
                    {showValue && <span className="font-semibold text-primary-dark">{clamped}%</span>}
                </div>
            )}
            <div
                role="progressbar"
                aria-valuenow={clamped}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-label={label ?? 'Progress'}
                className="h-2.5 w-full overflow-hidden rounded-full bg-primary-light"
            >
                <div
                    className="h-full rounded-full bg-primary transition-[width] duration-500"
                    style={{ width: `${clamped}%` }}
                />
            </div>
        </div>
    );
}
