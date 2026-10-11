import { Infinity as InfinityIcon, Lightbulb, Pi, Radical, Sparkle } from '@phosphor-icons/react';
import StudyDoodle from '@/components/StudyDoodle';
import { cn } from '@/lib/utils';

export default function WhiteboardDoodles({ className }: { className?: string }) {
    return (
        <div aria-hidden="true" className={cn('whiteboard-doodles pointer-events-none absolute inset-0 overflow-hidden select-none', className)}>
            <div className="board-doodle -left-8 top-[5%] w-40 sm:left-[2%] sm:top-[15%] sm:w-48 xl:left-[6%] xl:w-56">
                <StudyDoodle className="h-auto w-full" />
            </div>

            <svg
                viewBox="0 0 100 160"
                fill="none"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
                focusable="false"
                className="board-doodle -right-1 top-[3%] w-16 sm:right-[6%] sm:top-[13%] sm:w-24 xl:right-[9%]"
            >
                <g transform="rotate(18 50 80)">
                    <path d="M35 33q15-8 30 0v85l-15 25-15-25Z" fill="var(--color-accent)" fillOpacity="0.5" />
                    <path d="M35 34v-9q15-13 30 0v9" fill="var(--color-primary-light)" />
                    <path d="M35 44h30m-30 74 15-7 15 7m-15-7V47m-5 88h10" />
                    <circle cx="43" cy="69" r="2.5" fill="currentColor" stroke="none" />
                    <circle cx="57" cy="69" r="2.5" fill="currentColor" stroke="none" />
                    <path d="M44 79q6 7 12 0" />
                    <path d="m31 91-9-8m47 8 9-8" />
                </g>
                <path d="m14 30-6-4m75 19 7-4m-6 12 9 1" strokeOpacity="0.5" />
            </svg>

            <div className="board-doodle left-[30%] top-[9%] hidden sm:block">
                <Lightbulb size={52} weight="duotone" />
            </div>
            <div className="board-doodle right-[29%] top-[11%] hidden text-accent sm:block">
                <Pi size={48} weight="bold" />
            </div>

            <svg
                viewBox="0 0 140 150"
                fill="none"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
                focusable="false"
                className="board-doodle -left-5 bottom-[8%] w-28 sm:bottom-[14%] sm:left-[8%] sm:w-36"
            >
                <g transform="rotate(-12 70 75)">
                    <rect x="31" y="14" width="80" height="113" rx="15" fill="var(--color-primary-light)" />
                    <rect x="42" y="28" width="58" height="29" rx="7" fill="white" />
                    <text x="52" y="49" fill="currentColor" stroke="none" fontSize="19">2 + 2</text>
                    <path d="M47 72h7m-3.5-3.5v7m18-3.5h7m17-3 5 6m-5 0 5-6" />
                    <circle cx="51" cy="91" r="3" fill="currentColor" stroke="none" />
                    <circle cx="73" cy="91" r="3" fill="currentColor" stroke="none" />
                    <path d="M55 104q8 8 15 0" />
                    <rect x="88" y="88" width="12" height="23" rx="4" fill="var(--color-accent)" fillOpacity="0.6" />
                    <path d="m46 127-5 9H30m66-9 5 9h11M30 79l-13-7m95 7 12-9" />
                </g>
            </svg>

            <svg
                viewBox="0 0 180 100"
                fill="none"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
                focusable="false"
                className="board-doodle -right-7 bottom-[13%] w-32 sm:bottom-[15%] sm:right-[6%] sm:w-44"
            >
                <g transform="rotate(12 90 50)">
                    <rect x="16" y="32" width="149" height="43" rx="8" fill="var(--color-accent)" fillOpacity="0.4" />
                    <path d="M31 33v14m15-14v9m15-9v14m15-14v9m15-9v14m15-14v9m15-9v14m15-14v9m15-9v14" strokeWidth="2" />
                    <circle cx="76" cy="58" r="2.5" fill="currentColor" stroke="none" />
                    <circle cx="98" cy="58" r="2.5" fill="currentColor" stroke="none" />
                    <path d="M81 65q6 6 12 0" />
                </g>
            </svg>

            <svg
                viewBox="0 0 110 120"
                fill="none"
                stroke="currentColor"
                strokeWidth="3"
                strokeLinecap="round"
                strokeLinejoin="round"
                focusable="false"
                className="board-doodle left-[38%] top-[4%] w-12 sm:left-[3%] sm:top-[47%] sm:w-24"
            >
                <path d="m21 89 21-65 52 63Z" fill="var(--color-accent)" fillOpacity="0.3" />
                <path d="m34 81 14-39 30 40Z" />
                <path d="m20 102 26 3m22 0 21-2m-48-92 2-7" strokeOpacity="0.45" />
            </svg>
            <div className="board-doodle right-[28%] top-[6%] sm:right-[4%] sm:top-[44%]">
                <Sparkle size={48} weight="duotone" />
            </div>
            <div className="board-doodle bottom-[4%] left-[30%] sm:bottom-[12%] sm:left-[30%]">
                <InfinityIcon size={56} />
            </div>
            <div className="board-doodle bottom-[5%] right-[22%] text-accent sm:bottom-[11%] sm:right-[29%]">
                <Radical size={48} weight="bold" />
            </div>

            <svg
                viewBox="0 0 120 110"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
                focusable="false"
                className="board-doodle right-[14%] top-[29%] hidden w-24 xl:block"
            >
                <path d="M21 13v77h82m-73-25 24-30 20 13 23-26" />
                <path d="m90 24 7-2-1 8M20 33h84M20 54h84M20 75h84M43 13v78m21-78v78m21-78v78" strokeOpacity="0.2" />
            </svg>
            <svg
                viewBox="0 0 150 70"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.5"
                strokeLinecap="round"
                focusable="false"
                className="board-doodle left-[13%] top-[32%] hidden w-32 xl:block"
            >
                <path d="M7 42q18-31 34-9t31-3 32 8 33-12m-9 0 10-1-2 11" strokeDasharray="5 8" />
            </svg>
        </div>
    );
}
