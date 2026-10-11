import Button from '@/components/ui/Button';
import { cn } from '@/lib/utils';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';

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

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onCancel();
        };

        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = previousOverflow;
        };
    }, [open, onCancel]);

    if (!open) return null;

    // Escape animated page containers, whose transforms trap fixed positioning and stacking.
    return createPortal(
        <div className="fixed inset-0 z-50 isolate flex items-end justify-center p-4 sm:items-center">
            <button
                type="button"
                aria-label="Close dialog"
                className="backdrop-enter absolute inset-0 z-0 bg-ink/40"
                onClick={onCancel}
            />
            <div
                role="dialog"
                aria-modal="true"
                aria-label={title}
                className={cn(
                    'surface-enter relative z-10 max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto overscroll-contain rounded-3xl border border-line/80 bg-white p-6 shadow-soft',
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
        </div>,
        document.body,
    );
}
