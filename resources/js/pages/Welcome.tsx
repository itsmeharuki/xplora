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
        <GuestLayout>
            {/* Hero — owns the full first screen */}
            <section className="flex min-h-[calc(100dvh-4.5rem)] items-center justify-center px-4 py-16 sm:px-6">
                <div className="w-full max-w-6xl text-center">
                    <h1 className="mx-auto max-w-6xl text-5xl font-bold leading-[1.15] tracking-tight text-ink sm:text-7xl lg:text-8xl">
                        Explore Mathematics.
                        <span className="block text-primary-dark">Learn at Your Pace.</span>
                    </h1>
                    <p className="mx-auto mt-7 max-w-2xl text-base leading-relaxed text-muted sm:text-xl">
                        Xplora turns math review into a guided journey — short lessons, quick practice,
                        mini-games and visible progress.
                    </p>
                    <div className="mt-10 flex flex-col items-center justify-center gap-4 sm:flex-row">
                        <Link
                            href="/register"
                            className="inline-flex w-full items-center justify-center gap-2 rounded-full bg-primary-dark px-9 py-4 text-base font-bold text-white shadow-soft transition hover:bg-primary-dark/90 active:translate-y-px sm:w-auto"
                        >
                            Start Learning
                            <ArrowRight size={18} aria-hidden="true" />
                        </Link>
                        <Link
                            href="/login"
                            className="w-full rounded-full border border-primary-dark/25 bg-white px-9 py-4 text-base font-bold text-primary-dark transition hover:border-primary-dark/50 sm:w-auto"
                        >
                            I already have an account
                        </Link>
                    </div>
                    <p className="mt-8 flex items-center justify-center gap-2 text-base text-muted">
                        <Books size={17} aria-hidden="true" className="text-primary" />
                        {stats.terms} terms · {stats.topics} topics available
                    </p>
                </div>
            </section>

            {/* How Xplora works */}
            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <h2 className="text-center text-3xl font-bold text-ink sm:text-4xl">
                    How Xplora works
                </h2>
                <ol className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {steps.map((step, index) => (
                        <li
                            key={step.title}
                            className="rounded-3xl border border-line bg-white p-6 shadow-card transition duration-200 hover:-translate-y-1 hover:border-primary/40 hover:shadow-soft lg:p-7"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span
                                    aria-hidden="true"
                                    className="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary text-base font-bold text-white shadow-soft"
                                >
                                    {index + 1}
                                </span>
                                <step.icon size={26} aria-hidden="true" className="text-primary" />
                            </div>
                            <h3 className="mt-5 text-lg font-bold text-ink">{step.title}</h3>
                            <p className="mt-2 text-[15px] leading-relaxed text-muted">{step.body}</p>
                        </li>
                    ))}
                </ol>
            </section>

            {/* Features */}
            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <h2 className="text-center text-3xl font-bold text-ink sm:text-4xl">
                    Built for the way students actually study
                </h2>
                <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    {features.map((feature) => (
                        <div
                            key={feature.title}
                            className="rounded-3xl border border-line bg-white p-6 shadow-card transition duration-200 hover:-translate-y-1 hover:border-primary/40 hover:shadow-soft lg:p-7"
                        >
                            <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-primary-light text-primary-dark shadow-soft">
                                <feature.icon size={24} aria-hidden="true" weight="bold" />
                            </span>
                            <h3 className="mt-5 text-lg font-bold text-ink">{feature.title}</h3>
                            <p className="mt-2 text-[15px] leading-relaxed text-muted">
                                {feature.body}
                            </p>
                        </div>
                    ))}
                </div>
            </section>

            {/* Closing CTA */}
            <section className="mx-auto max-w-6xl px-4 pb-20 sm:px-6">
                <div className="relative overflow-hidden rounded-[2rem] bg-primary-dark px-6 py-14 text-center text-white shadow-soft sm:px-10 sm:py-16">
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
                        className="relative mt-8 inline-flex items-center gap-2 rounded-full bg-accent px-9 py-4 text-base font-bold text-ink transition hover:brightness-105 active:translate-y-px"
                    >
                        Create free account
                        <ArrowRight size={18} aria-hidden="true" />
                    </Link>
                </div>
            </section>
        </GuestLayout>
    );
}
