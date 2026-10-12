import { useCallback, useEffect, useRef, useState } from 'react';
import { postJson } from '@/lib/http';

interface GenerationState { status: 'queued' | 'running' | 'completed' | 'failed'; message: string }

export default function useContentGeneration(key: string, onReady: () => void) {
    const storageKey = `xplora:generation:${key}`;
    const [id, setId] = useState<string | null>(() => typeof window === 'undefined' ? null : sessionStorage.getItem(storageKey));
    const [starting, setStarting] = useState(false);
    const [message, setMessage] = useState('Preparing your content…');
    const [error, setError] = useState<string | null>(null);
    const ready = useRef(onReady);
    ready.current = onReady;
    const mounted = useRef(true);
    const startingRef = useRef(false);
    useEffect(() => { mounted.current = true; return () => { mounted.current = false; }; }, []);

    const watch = useCallback((generationId: string) => {
        sessionStorage.setItem(storageKey, generationId);
        setError(null);
        setId(generationId);
    }, [storageKey]);

    const run = async (url: string, data: unknown = {}) => {
        if (startingRef.current || id) return;
        startingRef.current = true;
        setStarting(true);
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
            setId(null);
        };
        const poll = async () => {
            try {
                const response = await fetch(`/generation/${id}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) throw new Error('Could not check generation. Refresh the page to reconnect or retry.');
                const state = await response.json() as GenerationState;
                if (stopped) return;
                setMessage(state.message);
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
                if (Date.now() - started > 15 * 60 * 1000) {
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

    return { run, watch, busy: starting || id !== null, message, error };
}
