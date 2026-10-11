import { cn } from '@/lib/utils';
import type { ButtonHTMLAttributes } from 'react';

interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: 'primary' | 'secondary' | 'ghost' | 'accent' | 'danger';
    loading?: boolean;
    block?: boolean;
}

const styles: Record<NonNullable<ButtonProps['variant']>, string> = {
    primary: 'action-primary',
    secondary: 'action-secondary',
    ghost: 'bg-transparent text-ink hover:bg-primary-light',
    accent: 'bg-accent text-ink shadow-card enabled:hover:brightness-105',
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
                'action-control',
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
