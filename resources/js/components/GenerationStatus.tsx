import { CircleNotch, Sparkle } from '@phosphor-icons/react';

export default function GenerationStatus({ label, message, status = 'running', progress = 0, elapsedSeconds = 0 }: {
    label: string; message?: string; status?: string; progress?: number; elapsedSeconds?: number;
}) {
    const elapsed = elapsedSeconds < 60 ? `${elapsedSeconds}s` : `${Math.floor(elapsedSeconds / 60)}m ${elapsedSeconds % 60}s`;
    return (
        <div aria-busy="true" className="my-4 rounded-2xl border border-primary/30 bg-primary-light/50 p-5">
            <div role="status" aria-live="polite" className="flex items-center gap-3 font-semibold text-primary-dark">
                <CircleNotch size={22} className="motion-safe:animate-spin" aria-hidden="true" />
                {label}
            </div>
            <p role="status" aria-live="polite" className="mt-2 text-sm text-muted">{message ?? 'Creating topic-related questions and checking the answers. Your content will appear here when ready.'}</p>
            <div className="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
                <span>{status === 'queued' ? 'Waiting to start' : progress > 0 ? `${progress}% of preparation steps finished` : 'Generation in progress'}</span>
                <span className="tabular-nums">{elapsed} elapsed</span>
            </div>
            <div role="progressbar" aria-label="Content preparation" aria-valuemin={0} aria-valuemax={100}
                aria-valuenow={progress > 0 ? progress : undefined} aria-valuetext={message}
                className="mt-2 h-2 overflow-hidden rounded-full bg-primary/10">
                <div className={`h-full rounded-full bg-primary motion-safe:animate-pulse motion-safe:transition-[width] motion-safe:duration-500 ${progress === 0 ? 'w-1/3' : ''}`}
                    style={progress > 0 ? { width: `${progress}%` } : undefined} />
            </div>
            {elapsedSeconds >= 30 && <p className="mt-3 text-xs text-muted">
                {status === 'queued' ? 'Still waiting for an available worker. Your request is saved; you can leave this page and return later.' : 'The AI is still processing. Longer topics and provider retries can take a few minutes.'}
            </p>}
            <div className="mt-4 space-y-2 motion-safe:animate-pulse" aria-hidden="true">
                <div className="h-3 w-3/4 rounded bg-primary/20" />
                <div className="h-3 w-full rounded bg-primary/10" />
                <div className="h-3 w-1/2 rounded bg-primary/20" />
            </div>
            <p className="mt-3 flex items-center gap-2 text-xs text-muted"><Sparkle aria-hidden="true" /> You can continue browsing. Generation runs in the background.</p>
        </div>
    );
}
