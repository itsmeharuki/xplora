import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Books,
    CalendarBlank,
    CheckCircle,
    GameController,
    Lightbulb,
    Lightning,
    Target,
} from '@phosphor-icons/react';
import GuestLayout from '@/layouts/GuestLayout';
import WhiteboardDoodles from '@/components/WhiteboardDoodles';

const steps = [
    {
        title: 'Pick a term',
        body: 'Three terms, one clear path. No confusion about what comes next.',
        icon: CalendarBlank,
    },
    {
        title: 'Learn in short blocks',
        body: 'Read a concept, see a worked example, watch a 3-minute video.',
        icon: Books,
    },
    {
        title: 'Practice without pressure',
        body: 'Evaluate yourself, make mistakes, retry as often as you need.',
        icon: Target,
    },
    {
        title: 'See your progress',
        body: 'Watch each term fill up as topics are completed.',
        icon: CheckCircle,
    },
];

const features = [
    {
        title: 'Short lessons',
        body: 'Bite-sized sections built for phones and short study sessions.',
        icon: Lightbulb,
    },
    {
        title: 'Mini-games',
        body: 'Number-matching activities that reinforce what you just learned.',
        icon: GameController,
    },
    {
        title: 'Instant feedback',
        body: 'See why an answer works the moment you submit it.',
        icon: Lightning,
    },
    {
        title: 'Term assessments',
        body: 'A cumulative check at the end of every term — retake anytime.',
        icon: CalendarBlank,
    },
];

export default function Welcome({ stats }: { stats: { terms: number; topics: number } }) {
    return (
        <GuestLayout background="whiteboard">
            {/* Hero — owns the full first screen */}
            <section className="whiteboard-hero relative isolate flex min-h-[calc(100dvh-4.5rem)] items-center justify-center overflow-hidden px-5 py-28 sm:px-6 sm:py-32">
                <WhiteboardDoodles />
                <div className="relative z-10 w-full max-w-6xl text-center">
                    <p className="eyebrow mb-6 inline-flex -rotate-2 items-center gap-2 rounded-full border border-primary-dark/20 bg-accent/20 px-4 py-2 shadow-card">
                        <span aria-hidden="true" className="h-1.5 w-1.5 rounded-full bg-primary" />
                        Your mathematics study space
                    </p>
                    <h1 className="mx-auto max-w-5xl text-[clamp(2.5rem,5.5vw,4.75rem)] font-normal leading-[1.15] tracking-[-0.04em] text-ink">
                        Explore Mathematics.
                        <span className="relative mx-auto block w-fit italic text-primary-dark">
                            Learn at Your Pace.
                            <svg aria-hidden="true" focusable="false" viewBox="0 0 600 18" preserveAspectRatio="none" className="pointer-events-none absolute -bottom-3 left-[3%] h-3 w-[94%] text-accent sm:-bottom-4 sm:h-4">
                                <path className="marker-underline" d="M5 12q145-11 290-5t300-2" fill="none" stroke="currentColor" strokeWidth="7" strokeLinecap="round" />
                            </svg>
                        </span>
                    </h1>
                    <p className="mx-auto mt-9 max-w-xl text-base leading-relaxed text-muted sm:mt-10 sm:text-lg">
                        Xplora turns math review into a guided journey — short lessons, quick practice,
                        mini-games and visible progress.
                    </p>
                    <div className="mt-9 flex flex-col items-center justify-center gap-3 sm:flex-row">
                        <Link
                            href="/register"
                            className="action-control action-primary group w-full px-7 py-3.5 sm:w-auto"
                        >
                            Start Learning
                            <ArrowRight size={18} aria-hidden="true" className="transition-transform group-hover:translate-x-1" />
                        </Link>
                        <Link
                            href="/login"
                            className="action-control action-secondary w-full px-7 py-3.5 sm:w-auto"
                        >
                            I already have an account
                        </Link>
                    </div>
                    <p className="mt-8 flex items-center justify-center gap-2 text-xs font-medium text-muted sm:text-sm">
                        <Books size={17} aria-hidden="true" className="text-primary-dark" />
                        {stats.terms} terms · {stats.topics} topics available
                    </p>
                </div>
                <div aria-hidden="true" className="pointer-events-none absolute bottom-4 left-1/2 flex h-5 w-40 -translate-x-1/2 items-end justify-center gap-3 rounded-b-lg border-b-2 border-primary-dark/15 bg-primary-light/25 pb-1 sm:bottom-5">
                    <span className="h-2 w-10 -rotate-3 rounded-full border-r-8 border-primary-dark bg-primary/70" />
                    <span className="h-2 w-9 rotate-2 rounded-full border-r-8 border-ink/50 bg-accent/70" />
                    <span className="h-3 w-7 rounded-sm border border-primary-dark/15 bg-primary-light" />
                </div>
            </section>

            {/* How Xplora works */}
            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <p className="eyebrow mb-3 text-center">A clear path forward</p>
                <h2 className="text-center text-3xl font-normal text-ink sm:text-4xl">
                    How Xplora works
                </h2>
                <ol className="stagger-enter mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {steps.map((step, index) => (
                        <li
                            key={step.title}
                            className="playful-card paper-tape group p-6 hover:-translate-y-1 hover:border-primary-dark/50 hover:shadow-soft lg:p-7"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span
                                    aria-hidden="true"
                                    className="flex h-9 w-9 -rotate-6 items-center justify-center rounded-xl border border-primary-dark/20 bg-accent/25 font-sans text-sm font-bold tabular-nums text-primary-dark shadow-card"
                                >
                                    {String(index + 1).padStart(2, '0')}
                                </span>
                                <span className="icon-tile h-10 w-10">
                                    <step.icon size={22} aria-hidden="true" />
                                </span>
                            </div>
                            <h3 className="mt-5 text-base font-bold text-ink">{step.title}</h3>
                            <p className="mt-2 text-sm leading-relaxed text-muted">{step.body}</p>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Features */}
            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <p className="eyebrow mb-3 text-center">Made for your study routine</p>
                <h2 className="text-center text-3xl font-normal text-ink sm:text-4xl">
                    Built for the way students actually study
                </h2>
                <div className="stagger-enter mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {features.map((feature) => (
                        <div
                            key={feature.title}
                            className="playful-card paper-tape group p-6 hover:-translate-y-1 hover:border-primary-dark/50 hover:shadow-soft lg:p-7"
                        >
                            <span className="icon-tile h-11 w-11">
                                <feature.icon size={23} aria-hidden="true" />
                            </span>
                            <h3 className="mt-5 text-base font-bold text-ink">{feature.title}</h3>
                            <p className="mt-2 text-sm leading-relaxed text-muted">
                                {feature.body}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            {/* Closing CTA */}
            <section className="mx-auto max-w-6xl px-4 pb-20 sm:px-6">
                <div className="study-banner relative overflow-hidden rounded-3xl px-6 py-14 text-center sm:px-10 sm:py-16">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -left-14 -top-14 h-44 w-44 rounded-full bg-white/10"
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -bottom-20 -right-10 h-52 w-52 rounded-full bg-white/10"
                    />
                    <h2 className="relative text-3xl font-bold sm:text-4xl">Ready to explore?</h2>
                    <p className="relative mx-auto mt-4 max-w-xl text-base leading-relaxed text-white/80">
                        Create your account with just a username and password — no long forms.
                    </p>
                    <Link
                        href="/register"
                        className="action-control relative mt-8 bg-accent px-7 py-3.5 text-ink hover:brightness-105"
                    >
                        Create free account
                        <ArrowRight size={18} aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </GuestLayout>
    );
}
