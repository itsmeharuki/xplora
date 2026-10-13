import { useCallback, useEffect, useRef, useState } from 'react';

export interface ModuleSyncState {
    status: 'queued' | 'running' | 'completed' | 'failed';
    progress: number;
    message: string;
    error: string | null;
    video_status?: string | null;
    background?: boolean;
    categories: { id: number; title: string; questions: number; required: number; quiz_ready: boolean; game_ready: boolean; status: string }[];
}

export default function useModuleSync(topicId: number, autoStart: boolean, onReady: () => void) {
    const [state, setState] = useState<ModuleSyncState | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const active = useRef(false);
    const controller = useRef<AbortController | null>(null);
    const ready = useRef(onReady);
    ready.current = onReady;
    const url = `/admin/topics/${topicId}/document/sync`;
    const request = async (signal: AbortSignal, method: 'GET' | 'POST'): Promise<ModuleSyncState> => {
        const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
        const response = await fetch(url, {
            method, signal, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie ? decodeURIComponent(cookie.slice(11)) : '' },
        });
        const payload = await response.json().catch(() => ({})) as ModuleSyncState & { errors?: Record<string, string[]> };
        if (!response.ok) throw new Error(Object.values(payload.errors ?? {}).flat()[0] ?? payload.message ?? 'Sync could not connect. Retry to continue from your saved progress.');
        return payload;
    };
    const start = useCallback(async () => {
        if (active.current) return;
        active.current = true;
        const abort = new AbortController();
        controller.current = abort;
        setBusy(true);
        setError(null);
        try {
            let current = await request(abort.signal, 'GET');
            setState(current);
            if (current.background && current.status !== 'completed') {
                current = await request(abort.signal, 'POST');
                setState(current);
            }
            while (current.status !== 'completed') {
                if (abort.signal.aborted) return;
                if (current.background && current.status === 'failed') throw new Error(current.error ?? current.message);
                if (current.background) {
                    await new Promise<void>((resolve) => {
                        const timer = setTimeout(resolve, 2000);
                        abort.signal.addEventListener('abort', () => { clearTimeout(timer); resolve(); }, { once: true });
                    });
                    if (abort.signal.aborted) return;
                }
                current = await request(abort.signal, current.background ? 'GET' : 'POST');
                if (abort.signal.aborted) return;
                setState(current);
            }
            if (current.video_status === 'pending' && !abort.signal.aborted) {
                setState({ ...current, message: 'Lesson, assessment, and games are ready. Finding a related YouTube video…' });
                current = await request(abort.signal, 'POST');
                if (!abort.signal.aborted) setState(current);
            }
            if (!abort.signal.aborted) ready.current();
        } catch (failure) {
            if (!abort.signal.aborted) setError(failure instanceof Error ? failure.message : 'Sync stopped. Retry to continue.');
        } finally {
            if (controller.current === abort) {
                active.current = false;
                if (!abort.signal.aborted) setBusy(false);
            }
        }
    }, [url]);
    const pause = () => { controller.current?.abort(); active.current = false; setBusy(false); };
    useEffect(() => {
        if (autoStart) void start();
        return () => { controller.current?.abort(); active.current = false; };
    }, [topicId]);

    return { state, busy, error, start, pause };
}
