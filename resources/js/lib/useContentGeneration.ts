import { useCallback, useEffect, useRef, useState } from 'react';
import { postJson } from '@/lib/http';

interface GenerationState { status: 'queued' | 'running' | 'completed' | 'failed'; message: string; progress?: number; created_at?: string | null; updated_at?: string | null }

export default function useContentGeneration(key: string, onReady: () => void) {
    const storageKey = `xplora:generation:${key}`;
    const [id, setId] = useState<string | null>(() => typeof window === 'undefined' ? null : sessionStorage.getItem(storageKey));
    const [starting, setStarting] = useState(false);
    const [message, setMessage] = useState('Preparing your content…');
    const [status, setStatus] = useState<GenerationState['status']>('queued');
    const [progress, setProgress] = useState(0);
    const [startedAt, setStartedAt] = useState<number | null>(null);
    const [elapsedSeconds, setElapsedSeconds] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const ready = useRef(onReady);
    ready.current = onReady;
    const mounted = useRef(true);
    const startingRef = useRef(false);
    const activeId = useRef(id);
    activeId.current = id;
    useEffect(() => { mounted.current = true; return () => { mounted.current = false; }; }, []);

    const watch = useCallback((generationId: string) => {
        if (activeId.current === generationId || sessionStorage.getItem(`${storageKey}:finished`) === generationId) return;
        activeId.current = generationId;
        sessionStorage.setItem(storageKey, generationId);
        setError(null);
        setId(generationId);
        setStatus('queued');
        setProgress(0);
        setMessage('Queued. Generation will begin when a worker is available.');
        setStartedAt(Date.now());
    }, [storageKey]);

    const run = async (url: string, data: unknown = {}) => {
        if (startingRef.current || id) return;
        startingRef.current = true;
        setStarting(true);
        setStatus('queued');
        setProgress(0);
        setMessage('Starting your generation request…');
        setStartedAt(Date.now());
        setError(null);
        try {
            const result = await postJson<{ id: string }>(url, data);
            if (mounted.current) watch(result.id);
        } catch (failure) {
            if (mounted.current) setError(failure instanceof Error ? failure.message : 'Generation could not start. Please retry.');
        } finally {
            startingRef.current = false;
            if (mounted.current) setStarting(false);
        }
    };

    useEffect(() => {
        if (!id) return;
        let stopped = false;
        let timer: ReturnType<typeof setTimeout>;
        const controller = new AbortController();
        const started = Date.now();
        const finish = () => {
            sessionStorage.removeItem(storageKey);
            sessionStorage.setItem(`${storageKey}:finished`, id);
            activeId.current = null;
            setId(null);
        };
        const poll = async () => {
            try {
                const response = await fetch(`/generation/${id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) throw new Error('Could not check generation. Refresh the page to reconnect or retry.');
                const state = await response.json() as GenerationState;
                if (stopped) return;
                setMessage(state.message);
                setStatus(state.status);
                setProgress(state.progress ?? 0);
                const createdAt = state.created_at ? Date.parse(state.created_at) : NaN;
                if (Number.isFinite(createdAt)) setStartedAt(createdAt);
                if (state.status === 'completed') {
                    finish();
                    ready.current();
                    return;
                }
                if (state.status === 'failed') {
                    finish();
                    setError(state.message);
                    return;
                }
                const updatedAt = state.updated_at ? Date.parse(state.updated_at) : createdAt;
                if (Date.now() - (Number.isFinite(updatedAt) ? updatedAt : started) > 15 * 60 * 1000) {
                    setId(null);
                    setError('Generation is taking longer than expected. You can continue browsing and refresh later to check your content.');
                    return;
                }
                timer = setTimeout(poll, 2000);
            } catch (failure) {
                if (stopped) return;
                setId(null);
                setError(failure instanceof Error ? failure.message : 'Connection lost. Refresh to reconnect.');
            }
        };
        void poll();
        return () => { stopped = true; clearTimeout(timer); controller.abort(); };
    }, [id, storageKey]);

    const busy = starting || id !== null;
    useEffect(() => {
        if (!busy || startedAt === null) return;
        const update = () => setElapsedSeconds(Math.max(0, Math.floor((Date.now() - startedAt) / 1000)));
        update();
        const timer = setInterval(update, 1000);
        return () => clearInterval(timer);
    }, [busy, startedAt]);

    return { run, watch, busy, message, status, progress, elapsedSeconds, error };
}
