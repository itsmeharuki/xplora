import Button from '@/components/ui/Button';
import { cn } from '@/lib/utils';
import { useEffect, useId, useRef } from 'react';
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
    const titleId = useId();
    const descriptionId = useId();
    const dialog = useRef<HTMLDivElement>(null);
    const cancel = useRef(onCancel);

    useEffect(() => {
        cancel.current = onCancel;
    }, [onCancel]);

    useEffect(() => {
        if (!open) return;

        const trigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        dialog.current?.querySelector<HTMLButtonElement>('[data-dialog-cancel]')?.focus();

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                cancel.current();
            }

            if (event.key !== 'Tab' || !dialog.current) return;

            const controls = [...dialog.current.querySelectorAll<HTMLElement>('a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])')]
                .filter((element) => element.getClientRects().length > 0);
            const first = controls[0];
            const last = controls[controls.length - 1];

            if (!first) {
                event.preventDefault();
                dialog.current.focus();
            } else if (event.shiftKey && (document.activeElement === first || !dialog.current.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !dialog.current.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        };

        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = previousOverflow;
            if (trigger?.isConnected) trigger.focus();
        };
    }, [open]);

    if (!open) return null;

    // Escape animated page containers, whose transforms trap fixed positioning and stacking.
    return createPortal(
        <div className="fixed inset-0 z-50 isolate flex items-end justify-center p-4 sm:items-center">
            <button
                type="button"
                aria-label="Close dialog"
                tabIndex={-1}
                className="backdrop-enter absolute inset-0 z-0 bg-ink/40"
                onClick={onCancel}
            />
            <div
                ref={dialog}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                aria-describedby={description ? descriptionId : undefined}
                aria-busy={busy}
                tabIndex={-1}
                className={cn(
                    'surface-enter relative z-10 max-h-[calc(100dvh-2rem)] w-full max-w-md overflow-y-auto overscroll-contain rounded-3xl border border-line/80 bg-white p-6 shadow-soft',
                )}
            >
                <h2 id={titleId} className="break-words text-lg font-bold text-ink">{title}</h2>
                {description && <p id={descriptionId} className="mt-2 text-sm text-muted">{description}</p>}
                {children && <div className="mt-4">{children}</div>}
                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <Button data-dialog-cancel variant="secondary" onClick={onCancel} disabled={busy}>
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
