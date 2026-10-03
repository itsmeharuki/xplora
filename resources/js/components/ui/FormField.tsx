import { cn } from '@/lib/utils';
import type { InputHTMLAttributes, SelectHTMLAttributes, TextareaHTMLAttributes } from 'react';

interface FieldProps {
    label?: string;
    error?: string | null;
    hint?: string;
    className?: string;
}

function FieldWrapper({ label, error, hint, className, children, htmlFor }: FieldProps & { children: React.ReactNode; htmlFor?: string }) {
    return (
        <div className={cn('w-full', className)}>
            {label && (
                <label htmlFor={htmlFor} className="mb-1.5 block text-sm font-semibold text-ink">
                    {label}
                </label>
            )}
            {children}
            {error ? (
                <p role="alert" className="mt-1.5 text-sm font-medium text-red-600">
                    {error}
                </p>
            ) : (
                hint && <p className="mt-1.5 text-sm text-muted">{hint}</p>
            )}
        </div>
    );
}

const controlClass =
    'w-full rounded-2xl border border-line bg-white px-4 py-3 text-sm text-ink placeholder:text-muted/70 transition focus:border-primary focus:outline-none focus:ring-4 focus:ring-primary/15 disabled:bg-gray-50';

export function Input({
    label,
    error,
    hint,
    className,
    id,
    ...props
}: InputHTMLAttributes<HTMLInputElement> & FieldProps) {
    return (
        <FieldWrapper label={label} error={error} hint={hint} className={className} htmlFor={id}>
            <input id={id} className={cn(controlClass, error && 'border-red-400')} {...props} />
        </FieldWrapper>
    );
}

export function Textarea({
    label,
    error,
    hint,
    className,
    id,
    ...props
}: TextareaHTMLAttributes<HTMLTextAreaElement> & FieldProps) {
    return (
        <FieldWrapper label={label} error={error} hint={hint} className={className} htmlFor={id}>
            <textarea
                id={id}
                className={cn(controlClass, 'min-h-28 resize-y', error && 'border-red-400')}
                {...props}
            />
        </FieldWrapper>
    );
}

export function Select({
    label,
    error,
    hint,
    className,
    id,
    children,
    ...props
}: SelectHTMLAttributes<HTMLSelectElement> & FieldProps) {
    return (
        <FieldWrapper label={label} error={error} hint={hint} className={className} htmlFor={id}>
            <select id={id} className={cn(controlClass, 'appearance-none', error && 'border-red-400')} {...props}>
                {children}
            </select>
        </FieldWrapper>
    );
}
