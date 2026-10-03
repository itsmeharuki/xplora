import { cn } from '@/lib/utils';
import type { ButtonHTMLAttributes } from 'react';

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: 'primary' | 'secondary' | 'ghost' | 'accent' | 'danger';
    loading?: boolean;
    block?: boolean;
}

const styles: Record<NonNullable<ButtonProps['variant']>, string> = {
    primary:
        'bg-primary-dark text-white shadow-soft hover:bg-primary-dark/90 active:translate-y-px',
    secondary:
        'bg-white text-primary-dark border border-primary-dark/25 hover:border-primary-dark/50 hover:bg-primary-light/50',
    ghost: 'bg-transparent text-ink hover:bg-primary-light',
    accent: 'bg-accent text-ink shadow-soft hover:brightness-105 active:translate-y-px',
    danger: 'bg-red-600 text-white hover:bg-red-700',
};

export default function Button({
    variant = 'primary',
    loading = false,
    block = false,
    disabled,
    className,
    children,
    type = 'button',
    ...props
}: ButtonProps) {
    return (
        <button
            type={type}
            disabled={disabled || loading}
            className={cn(
                'inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-6 py-2.5 text-sm font-semibold transition',
                'disabled:cursor-not-allowed disabled:opacity-60',
                styles[variant],
                block && 'w-full',
                className,
            )}
            {...props}
        >
            {loading && (
                <span
                    aria-hidden="true"
                    className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent"
                />
            )}
            {children}
        </button>
    );
}
