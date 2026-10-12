import { useEffect, useRef, useState } from 'react';

function csrfHeaders(): Record<string, string> {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '' };
}

export default function useDocumentUpload(maxBytes: number) {
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const controller = useRef<AbortController | null>(null);
    const uploadId = useRef<string | null>(null);
    const active = useRef(false);
    const mounted = useRef(true);

    const discard = (id: string) => fetch(`/admin/topic-document-uploads/${id}`, {
        method: 'DELETE', headers: csrfHeaders(), credentials: 'same-origin', keepalive: true,
    }).catch(() => undefined);

    const cancel = () => controller.current?.abort();
    useEffect(() => {
        mounted.current = true;
        return () => { mounted.current = false; controller.current?.abort(); };
    }, []);

    const upload = async (file: File): Promise<string | null> => {
        if (active.current) return null;
        if (file.size < 1 || file.size > maxBytes) {
            setError('Choose a document that is 5 GB or smaller.');
            return null;
        }
        active.current = true;
        setBusy(true);
        setError(null);
        setProgress(0);
        const abort = new AbortController();
        controller.current = abort;
        const request = async <T,>(url: string, body: FormData | string): Promise<T> => {
            const response = await fetch(url, {
                method: 'POST', headers: { ...csrfHeaders(), ...(typeof body === 'string' ? { 'Content-Type': 'application/json' } : {}) },
                body, credentials: 'same-origin', signal: abort.signal,
            });
            if (!response.ok) {
                const data = await response.json().catch(() => ({})) as { message?: string; errors?: Record<string, string[]> };
                throw new Error(Object.values(data.errors ?? {}).flat()[0] ?? data.message ?? 'Upload failed. Please retry.');
            }
            return response.json() as Promise<T>;
        };
        try {
            const { id, chunk_bytes } = await request<{ id: string; chunk_bytes: number }>('/admin/topic-document-uploads', JSON.stringify({
                name: file.name, size: file.size, extension: file.name.split('.').pop()?.toLowerCase(),
            }));
            uploadId.current = id;
            let offset = 0;
            while (offset < file.size) {
                const chunk = file.slice(offset, offset + chunk_bytes);
                let saved: { offset: number; complete: boolean } | null = null;
                for (let attempt = 0; attempt < 3; attempt++) {
                    const body = new FormData();
                    body.set('offset', String(offset));
                    body.set('chunk', chunk, 'chunk.bin');
                    try {
                        saved = await request(`/admin/topic-document-uploads/${id}`, body);
                        break;
                    } catch (failure) {
                        if (abort.signal.aborted || attempt === 2) throw failure;
                        await new Promise((resolve) => setTimeout(resolve, 1000 * (attempt + 1)));
                    }
                }
                if (!saved || saved.offset <= offset || saved.offset > file.size) throw new Error('Upload returned an invalid position. Please retry.');
                offset = saved.offset;
                if (mounted.current) setProgress(Math.floor(offset / file.size * 100));
            }
            uploadId.current = null;
            return id;
        } catch (failure) {
            if (uploadId.current) void discard(uploadId.current);
            uploadId.current = null;
            if (mounted.current) setError(abort.signal.aborted ? 'Upload cancelled.' : failure instanceof Error ? failure.message : 'Upload failed. Please retry.');
            return null;
        } finally {
            active.current = false;
            if (mounted.current) setBusy(false);
        }
    };

    return { upload, cancel, busy, progress, error };
}
