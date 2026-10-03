import Button from '@/components/ui/Button';
import { cn } from '@/lib/utils';
import { useEffect } from 'react';

export default function Modal({
    open,
    title,
    description,
    children,
    confirmLabel = 'Confirm',
    cancelLabel = 'Cancel',
    onConfirm,
    onCancel,
    busy = false,
}: {
    open: boolean;
    title: string;
    description?: string;
    children?: React.ReactNode;
    confirmLabel?: string;
    cancelLabel?: string;
    onConfirm: () => void;
    onCancel: () => void;
    busy?: boolean;
}) {
    useEffect(() => {
        if (!open) return;

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onCancel();
        };

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [open, onCancel]);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center">
            <button
                type="button"
                aria-label="Close dialog"
                className="absolute inset-0 bg-ink/40"
                onClick={onCancel}
            />
            <div
                role="dialog"
                aria-modal="true"
                aria-label={title}
                className={cn(
                    'relative w-full max-w-md rounded-3xl bg-white p-6 shadow-soft page-enter',
                )}
            >
                <h2 className="text-lg font-bold text-ink">{title}</h2>
                {description && <p className="mt-2 text-sm text-muted">{description}</p>}
                {children && <div className="mt-4">{children}</div>}
                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <Button variant="secondary" onClick={onCancel} disabled={busy}>
                        {cancelLabel}
                    </Button>
                    <Button onClick={onConfirm} loading={busy}>
                        {confirmLabel}
                    </Button>
                </div>
            </div>
        </div>
    );
}
