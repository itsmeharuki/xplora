import { cn } from '@/lib/utils';

export default function StudyDoodle({ className }: { className?: string }) {
    return (
        <svg
            aria-hidden="true"
            focusable="false"
            viewBox="0 0 240 160"
            className={cn('overflow-visible text-primary-dark', className)}
            fill="none"
            stroke="currentColor"
            strokeWidth="2.5"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <ellipse cx="126" cy="150" rx="54" ry="5" fill="currentColor" fillOpacity="0.1" stroke="none" />
            <g className="float-doodle">
                <path d="M43 55 58 26 69 56Z" fill="var(--color-accent)" fillOpacity="0.5" />
                <path d="m51 50 6-13 5 13" strokeWidth="1.5" />
                <path d="m32 82 8-5m-7 20 10 2" strokeWidth="2" />
            </g>
            <g transform="rotate(-5 122 85)">
                <rect x="78" y="31" width="93" height="112" rx="13" fill="var(--color-primary-light)" strokeOpacity="0.25" transform="translate(5 5)" />
                <rect x="73" y="26" width="93" height="112" rx="13" fill="white" />
                <path d="M87 27v110" strokeOpacity="0.35" />
                <path d="M74 39h12m-12 18h12m-12 18h12m-12 18h12m-12 18h12m-12 18h12" strokeWidth="3" />
                <path d="M98 43h43m-43 33h45m-45 46h44" strokeOpacity="0.15" />
                <text x="109" y="70" fill="currentColor" stroke="none" fontSize="27">x²</text>
                <circle cx="114" cy="91" r="3" fill="currentColor" stroke="none" />
                <circle cx="141" cy="91" r="3" fill="currentColor" stroke="none" />
                <ellipse cx="104" cy="101" rx="6" ry="3.5" fill="var(--color-accent)" fillOpacity="0.65" stroke="none" />
                <ellipse cx="151" cy="101" rx="6" ry="3.5" fill="var(--color-accent)" fillOpacity="0.65" stroke="none" />
                <path d="M119 101q8 11 17 0" />
                <path d="m103 139-5 8h-10m53-8 5 8h10" />
            </g>
            <path d="M71 94q-18 8-20-4m-4-4 4 4 4-5" />
            <g className="doodle-wave">
                <path d="M170 89q18-6 16-22m0 0-5-7m5 7 4-9m-4 9 8-3" />
            </g>
            <g className="float-doodle" style={{ animationDelay: '-2s' }}>
                <path d="m205 34 3 10 10 3-10 3-3 10-3-10-10-3 10-3Z" fill="var(--color-accent)" />
                <path d="m193 104 13-2m-4-7 2 15" strokeWidth="2" />
            </g>
            <path className="doodle-line" d="M18 119q17-11 29 1t24 0" strokeOpacity="0.3" />
        </svg>
    );
}
