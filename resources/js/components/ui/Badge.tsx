import { cn } from '@/lib/utils';

type Tone = 'green' | 'yellow' | 'gray' | 'red';

const tones: Record<Tone, string> = {
    green: 'bg-primary-light text-primary-dark',
    yellow: 'bg-accent/25 text-[#8a6d00]',
    gray: 'bg-gray-100 text-muted',
    red: 'bg-red-50 text-red-700',
};

export default function Badge({
    children,
    tone = 'gray',
    className,
}: {
    children: React.ReactNode;
    tone?: Tone;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full border border-current/8 px-2.5 py-1 text-[11px] font-medium leading-tight',
                tones[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}
