import { Compass, XCircle } from '@phosphor-icons/react';
import type { IconProps } from '@phosphor-icons/react';
import type { ComponentType } from 'react';
import Button from '@/components/ui/Button';
import { cn } from '@/lib/utils';

export function EmptyState({
    title,
    description,
    action,
    icon: Icon = Compass,
    className,
}: {
    title: string;
    description?: string;
    action?: React.ReactNode;
    /** Swap the default compass for a context-specific icon. */
    icon?: ComponentType<IconProps>;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center rounded-3xl border border-dashed border-line bg-white/70 px-6 py-12 text-center',
                className,
            )}
        >
            <div
                aria-hidden="true"
                className="mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-primary-light text-primary-dark"
            >
                <Icon size={32} />
            </div>
            <h3 className="text-base font-bold text-ink">{title}</h3>
            {description && <p className="mt-1.5 max-w-sm text-sm leading-relaxed text-muted">{description}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}

export function ErrorState({
    title = 'Something went wrong',
    description = 'We could not load this content. Please try again.',
    onRetry,
    className,
}: {
    title?: string;
    description?: string;
    onRetry?: () => void;
    className?: string;
}) {
    return (
        <div
            role="alert"
            className={cn(
                'rounded-3xl border border-red-200 bg-red-50 px-6 py-8 text-center',
                className,
            )}
        >
            <div
                aria-hidden="true"
                className="mb-3 inline-flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-700"
            >
                <XCircle size={28} />
            </div>
            <h3 className="text-base font-bold text-red-800">{title}</h3>
            <p className="mt-1.5 text-sm leading-relaxed text-red-700">{description}</p>
            {onRetry && (
                <div className="mt-4">
                    <Button variant="secondary" onClick={onRetry}>
                        Retry
                    </Button>
                </div>
            )}
        </div>
    );
}

export function Skeleton({ className }: { className?: string }) {
    return (
        <div aria-hidden="true" className={cn('animate-pulse rounded-2xl bg-primary-light/60', className)} />
    );
}
