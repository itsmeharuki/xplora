import { CheckCircle, FloppyDisk, Note } from '@phosphor-icons/react';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import DrawingPad from '@/components/evaluation/DrawingPad';
import { cn } from '@/lib/utils';

/**
 * The student's own hand-drawn notebook page for one topic. The drawing is
 * saved to the server so it can be re-opened on any device.
 */
export default function TopicNotebook({
    saveUrl,
    initialDrawing,
    updatedAt,
}: {
    saveUrl: string;
    initialDrawing: string | null;
    updatedAt: string | null;
}) {
    const [drawing, setDrawing] = useState<string>(initialDrawing ?? '');
    const [saving, setSaving] = useState(false);
    const [savedAt, setSavedAt] = useState<string | null>(updatedAt);
    const [error, setError] = useState<string | null>(null);
    const savedRef = useRef<string>(initialDrawing ?? '');

    const dirty = drawing !== savedRef.current;

    const save = () => {
        setSaving(true);
        setError(null);

        router.put(
            saveUrl,
            { drawing },
            {
                preserveScroll: true,
                onSuccess: () => {
                    savedRef.current = drawing;
                    setSavedAt(new Date().toISOString());
                },
                onError: () => setError('We could not save your notebook. Please try again.'),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <Card className="page-enter">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex items-start gap-3">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-primary-light text-primary-dark">
                        <Note size={22} weight="duotone" />
                    </span>
                    <div>
                        <CardTitle>My notebook</CardTitle>
                        <p className="mt-0.5 text-sm text-muted">
                            Jot down formulas and work through examples while you read. Save your page to keep it with this topic.
                        </p>
                    </div>
                </div>
                <StatusPill savedAt={savedAt} dirty={dirty} />
            </div>

            <div className="mt-4">
                <DrawingPad value={drawing} onChange={setDrawing} height={280} ariaLabel="Notebook drawing area" />
            </div>

            {error && (
                <p role="alert" className="mt-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-2 text-sm font-medium text-red-700">
                    {error}
                </p>
            )}

            <div className="mt-4 flex flex-wrap items-center gap-3">
                <Button onClick={save} loading={saving} disabled={!dirty}>
                    <FloppyDisk size={16} weight="duotone" /> Save notebook
                </Button>
                {!dirty && (
                    <span className="inline-flex items-center gap-1 text-sm font-semibold text-primary-dark">
                        <CheckCircle size={16} weight="duotone" /> Up to date
                    </span>
                )}
            </div>
        </Card>
    );
}

function StatusPill({ savedAt, dirty }: { savedAt: string | null; dirty: boolean }) {
    const label = dirty
        ? 'Unsaved changes'
        : savedAt
          ? `Saved ${new Date(savedAt).toLocaleString()}`
          : 'Not saved yet';

    return (
        <span
            role="status"
            aria-live="polite"
            className={cn(
                'shrink-0 rounded-full px-3 py-1 text-xs font-bold',
                dirty ? 'bg-accent/25 text-[#8a6d00]' : 'bg-primary-light text-primary-dark',
            )}
        >
            {label}
        </span>
    );
}
