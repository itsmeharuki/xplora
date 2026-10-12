import { CircleNotch, Sparkle } from '@phosphor-icons/react';

export default function GenerationStatus({ label, message }: { label: string; message?: string }) {
    return (
        <div role="status" aria-live="polite" aria-busy="true" className="my-4 rounded-2xl border border-primary/30 bg-primary-light/50 p-5">
            <div className="flex items-center gap-3 font-semibold text-primary-dark">
                <CircleNotch size={22} className="motion-safe:animate-spin" aria-hidden="true" />
                {label}
            </div>
            <p className="mt-2 text-sm text-muted">{message ?? 'Creating topic-related questions and checking the answers. Your content will appear here when ready.'}</p>
            <div className="mt-4 space-y-2 motion-safe:animate-pulse" aria-hidden="true">
                <div className="h-3 w-3/4 rounded bg-primary/20" />
                <div className="h-3 w-full rounded bg-primary/10" />
                <div className="h-3 w-1/2 rounded bg-primary/20" />
            </div>
            <p className="mt-3 flex items-center gap-2 text-xs text-muted"><Sparkle aria-hidden="true" /> You can continue browsing. Generation runs in the background.</p>
        </div>
    );
}
