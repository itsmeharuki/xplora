import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type Phase = 'idle' | 'loading' | 'done';

/**
 * Slim progress bar pinned to the top of the viewport during Inertia
 * navigations — visible feedback the moment a link is clicked, even
 * before the new page's enter transition starts.
 */
export default function NavigationProgress() {
    const [phase, setPhase] = useState<Phase>('idle');

    useEffect(() => {
        const offStart = router.on('start', () => setPhase('loading'));
        const offFinish = router.on('finish', () =>
            setPhase((current) => (current === 'loading' ? 'done' : current)),
        );

        return () => {
            offStart();
            offFinish();
        };
    }, []);

    useEffect(() => {
        if (phase !== 'done') return undefined;

        const timer = setTimeout(() => setPhase('idle'), 350);

        return () => clearTimeout(timer);
    }, [phase]);

    return (
        <div
            aria-hidden="true"
            className={cn(
                'pointer-events-none fixed inset-x-0 top-0 z-[60] h-1 overflow-hidden transition-opacity duration-300',
                phase === 'idle' ? 'opacity-0' : 'opacity-100',
            )}
        >
            <div
                className={cn(
                    'h-full origin-left bg-gradient-to-r from-primary via-primary-dark to-accent transition-transform ease-out',
                    phase === 'idle' && 'scale-x-0',
                    phase === 'loading' && 'scale-x-[0.9] duration-700',
                    phase === 'done' && 'scale-x-100 duration-200',
                )}
            />
        </div>
    );
}
