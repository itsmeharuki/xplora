import { Link } from '@inertiajs/react';
import { CaretDown, Question } from '@phosphor-icons/react';

interface GuideStep {
    title: string;
    description: string;
    href?: string;
    action?: string;
}

export default function DashboardGuide({
    title,
    steps,
    defaultOpen = false,
}: {
    title: string;
    steps: GuideStep[];
    defaultOpen?: boolean;
}) {
    return (
        <details open={defaultOpen} className="playful-card group">
            <summary className="flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-3xl px-5 py-4 text-sm font-semibold text-ink marker:content-none sm:px-6 [&::-webkit-details-marker]:hidden">
                <Question size={22} className="shrink-0 text-primary-dark" aria-hidden="true" />
                <span className="min-w-0 flex-1">{title}</span>
                <CaretDown size={18} className="shrink-0 text-muted transition-transform group-open:rotate-180" aria-hidden="true" />
            </summary>
            <ol className="grid gap-4 border-t border-line px-5 py-5 sm:px-6 md:grid-cols-3">
                {steps.map((step, index) => (
                    <li key={step.title} className="flex min-w-0 items-start gap-3">
                        <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-light text-xs font-bold text-primary-dark">
                            {index + 1}
                        </span>
                        <div className="min-w-0">
                            <h3 className="text-sm font-bold text-ink">{step.title}</h3>
                            <p className="mt-1 text-sm leading-relaxed text-muted">{step.description}</p>
                            {step.href && step.action && (
                                step.href.startsWith('#') ? (
                                    <a href={step.href} className="mt-2 inline-flex min-h-11 items-center text-sm font-semibold text-primary-dark underline underline-offset-4">
                                        {step.action}
                                    </a>
                                ) : (
                                    <Link href={step.href} className="mt-2 inline-flex min-h-11 items-center text-sm font-semibold text-primary-dark underline underline-offset-4">
                                        {step.action}
                                    </Link>
                                )
                            )}
                        </div>
                    </li>
                ))}
            </ol>
        </details>
    );
}
