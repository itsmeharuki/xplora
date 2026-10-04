import { ArrowClockwise, ChartBar, Notebook, Target } from '@phosphor-icons/react';
import GuestLayout from '@/layouts/GuestLayout';

const values = [
    {
        Icon: Target,
        title: 'Clear targets',
        body: 'Every lesson, activity and evaluation has a single objective you can see before you start.',
    },
    {
        Icon: ArrowClockwise,
        title: 'Repeat without pressure',
        body: 'Attempt an evaluation as many times as you need — the score only tells you where to practice next.',
    },
    {
        Icon: ChartBar,
        title: 'See it in black and white',
        body: 'Progress, attempts and best scores are all visible on one page, so you always know what to study next.',
    },
    {
        Icon: Notebook,
        title: 'Learn in short blocks',
        body: 'Small lessons, quick checks and mini-games that fit into a short study session.',
    },
];

export default function About() {
    return (
        <GuestLayout>
            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-primary-dark">
                        About
                    </p>
                    <h1 className="mt-3 text-3xl font-bold leading-tight text-ink sm:text-4xl">
                        The story behind Xplora
                    </h1>
                </div>

                <p className="max-w-3xl text-base leading-relaxed text-muted">
                    Xplora is a small mathematics practice room built by a group of teachers, designers and
                    developers who were tired of practice that felt like a chore. We wanted to turn review
                    into something you could actually look forward to: a guided path through terms and topics,
                    short lessons, quick checks, mini-games and a progress page that tells you exactly where
                    you stand.
                </p>

                <div className="mt-10 grid gap-5 sm:grid-cols-2">
                    {values.map(({ Icon, title, body }) => (
                        <div
                            key={title}
                            className="rounded-3xl border border-line bg-white p-6 shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-soft"
                        >
                            <div
                                aria-hidden="true"
                                className="mb-3 flex h-11 w-11 items-center justify-center rounded-2xl bg-primary-light text-primary-dark shadow-soft"
                            >
                                <Icon size={24} weight="bold" />
                            </div>
                            <h2 className="text-lg font-bold text-ink">{title}</h2>
                            <p className="mt-2 text-sm leading-relaxed text-muted">{body}</p>
                        </div>
                    ))}
                </div>

                <section className="mt-14 rounded-3xl border border-line bg-white p-6 shadow-card sm:p-8">
                    <h2 className="text-xl font-bold text-ink">Base architecture</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted">
                        The application follows a clean separation between the React presentation layer and
                        the Laravel API behind it:
                    </p>
                    <ul className="mt-4 grid gap-4 sm:grid-cols-2">
                        {[
                            ['Pages', 'React pages under resources/js/pages/ route to dedicated Inertia views.'],
                            ['Components', 'Reusable UI sits in resources/js/components/ and is shared across pages.'],
                            ['Layouts', 'Shell components wrap every route so navigation stays in one place.'],
                            ['Controllers', 'Laravel controllers prepare the props each page receives.'],
                        ].map(([heading, body]) => (
                            <li key={heading}>
                                <div className="flex gap-3">
                                    <span className="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-primary" />
                                    <div>
                                        <p className="font-bold text-ink">{heading}</p>
                                        <p className="mt-0.5 text-sm leading-relaxed text-muted">{body}</p>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </GuestLayout>
    );
}
