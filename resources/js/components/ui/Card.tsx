import { cn } from '@/lib/utils';
import type { HTMLAttributes, ReactNode } from 'react';

interface CardProps extends HTMLAttributes<HTMLDivElement> {
    children: ReactNode;
    padded?: boolean;
}

export default function Card({ children, padded = true, className, ...props }: CardProps) {
    return (
        <div
            className={cn(
                'rounded-3xl border border-line bg-white shadow-card',
                padded && 'p-5 sm:p-6',
                className,
            )}
            {...props}
        >
            {children}
        </div>
    );
}

export function CardTitle({
    children,
    className,
    id,
}: {
    children: ReactNode;
    className?: string;
    id?: string;
}) {
    return (
        <h2 id={id} className={cn('text-lg font-bold text-ink', className)}>
            {children}
        </h2>
    );
}
