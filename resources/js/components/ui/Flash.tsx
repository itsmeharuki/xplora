import { usePage } from '@inertiajs/react';
import { CheckCircle, X, XCircle } from '@phosphor-icons/react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

/**
 * Shows session flash messages (success/error) as dismissible alerts.
 */
export default function Flash() {
    const { flash } = usePage<SharedProps>().props;
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (flash.success || flash.error) {
            setVisible(true);

            const timer = setTimeout(() => setVisible(false), 6000);

            return () => clearTimeout(timer);
        }

        return undefined;
    }, [flash.success, flash.error]);

    if (!visible || (!flash.success && !flash.error)) return null;

    const isError = Boolean(flash.error);

    return (
        <div
            role="status"
            className={cn(
                'mx-auto flex w-full max-w-3xl items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-medium shadow-card',
                isError ? 'border-red-200 bg-red-50 text-red-800' : 'border-primary/30 bg-primary-light text-primary-dark',
            )}
        >
            <span aria-hidden="true" className="mt-0.5 shrink-0">
                {isError ? <XCircle size={18} /> : <CheckCircle size={18} />}
            </span>
            <span className="flex-1">{isError ? flash.error : flash.success}</span>
            <button
                type="button"
                aria-label="Dismiss message"
                onClick={() => setVisible(false)}
                className="rounded-full p-1 hover:bg-black/5"
            >
                <X aria-hidden="true" size={14} />
            </button>
        </div>
    );
}
