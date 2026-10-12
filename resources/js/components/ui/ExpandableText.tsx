import { CaretDown, CaretUp } from '@phosphor-icons/react';
import { useEffect, useId, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

export default function ExpandableText({ text, label = 'text', className, textClassName }: {
    text: string;
    label?: string;
    className?: string;
    textClassName?: string;
}) {
    const id = useId();
    const paragraph = useRef<HTMLParagraphElement>(null);
    const [expanded, setExpanded] = useState(false);
    const [overflows, setOverflows] = useState(false);

    useEffect(() => {
        const element = paragraph.current;
        if (!element) return;

        const measure = () => {
            const lineHeight = Number.parseFloat(getComputedStyle(element).lineHeight);
            setOverflows(element.scrollHeight > lineHeight * 3 + 1);
        };
        const observer = new ResizeObserver(measure);
        observer.observe(element);
        measure();
        void document.fonts.ready.then(measure);

        return () => observer.disconnect();
    }, [text, expanded]);

    return (
        <div className={cn('min-w-0', className)}>
            <p ref={paragraph} id={id} className={cn('whitespace-pre-wrap text-sm leading-relaxed [overflow-wrap:anywhere]', textClassName, !expanded && 'line-clamp-3')}>{text}</p>
            {overflows && <button type="button" aria-expanded={expanded} aria-controls={id} aria-label={`${expanded ? 'Show less' : 'Read more'} ${label}`} onClick={() => setExpanded((current) => !current)} className="mt-1 inline-flex min-h-10 items-center gap-1 rounded-lg text-xs font-semibold text-primary-dark underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                {expanded ? 'Show less' : 'Read more'}
                {expanded ? <CaretUp size={14} aria-hidden="true" /> : <CaretDown size={14} aria-hidden="true" />}
            </button>}
        </div>
    );
}
