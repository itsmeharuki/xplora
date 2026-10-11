import { Link } from '@inertiajs/react';
import {
    ArrowClockwise,
    ArrowRight,
    ChartBar,
    GameController,
    Notebook,
    UsersThree,
} from '@phosphor-icons/react';
import WhiteboardDoodles from '@/components/WhiteboardDoodles';
import GuestLayout from '@/layouts/GuestLayout';

const values = [
    {
        Icon: Notebook,
        title: 'One idea at a time',
        body: 'Start with a short lesson and a worked example, then put what you have learned into practice.',
    },
    {
        Icon: GameController,
        title: 'Practice with a little play',
        body: 'Explore mini-games and quick questions that give you another way to work with new ideas.',
    },
    {
        Icon: ArrowClockwise,
        title: 'Room to try again',
        body: 'Revisit a lesson or retake an evaluation when you need another try. Each attempt helps you see what to practice next.',
    },
    {
        Icon: ChartBar,
        title: 'See your small wins',
        body: 'Follow the topics you have completed and the ones to return to, so your next step feels a little clearer.',
    },
];

export default function About() {
    return (
        <GuestLayout background="whiteboard">
            <section className="relative isolate overflow-hidden px-4 py-20 sm:px-6 sm:py-24">
                <div aria-hidden="true" className="pointer-events-none absolute inset-y-0 right-0 hidden w-[42%] overflow-hidden xl:block">
                    <WhiteboardDoodles className="workspace-doodles" />
                </div>
                <div className="relative z-10 mx-auto max-w-6xl">
                    <p className="eyebrow">About Xplora</p>
                    <h1 className="mt-4 max-w-3xl text-4xl font-normal leading-tight text-ink sm:text-5xl">
                        Small steps.
                        <span className="block italic text-primary-dark">More confidence.</span>
                    </h1>
                    <p className="mt-6 max-w-2xl text-base leading-relaxed text-muted sm:text-lg">
                        Learning mathematics takes curiosity, practice, and room to make mistakes.
                        Xplora is a study space where you can explore lessons, try new ideas, and
                        see your progress at your own pace.
                    </p>
                </div>
            </section>

            <div className="mx-auto max-w-6xl px-4 pb-20 sm:px-6">
                <section aria-labelledby="approach-heading">
                    <p className="eyebrow">A little progress, every day</p>
                    <h2 id="approach-heading" className="mt-3 text-3xl font-normal text-ink sm:text-4xl">
                        A friendlier way to study math
                    </h2>
                    <div className="stagger-enter mt-8 grid gap-5 sm:grid-cols-2">
                        {values.map(({ Icon, title, body }) => (
                            <div
                                key={title}
                                className="playful-card paper-tape group p-6 sm:p-7"
                            >
                                <div
                                    aria-hidden="true"
                                    className="icon-tile mb-4 h-11 w-11"
                                >
                                    <Icon size={24} weight="duotone" />
                                </div>
                                <h3 className="text-lg font-bold text-ink">{title}</h3>
                                <p className="mt-2 text-sm leading-relaxed text-muted">{body}</p>
                            </div>
                        ))}
                    </div>
                </section>

                <section aria-labelledby="community-heading" className="mt-14">
                    <p className="eyebrow">Learning with support</p>
                    <h2 id="community-heading" className="mt-3 text-3xl font-normal text-ink sm:text-4xl">
                        A place for students and teachers
                    </h2>
                    <div className="stagger-enter mt-8 grid gap-5 sm:grid-cols-2">
                        <div className="playful-card p-6 sm:p-7">
                            <Notebook size={28} weight="duotone" aria-hidden="true" className="mb-4 text-primary-dark" />
                            <h3 className="text-lg font-bold text-ink">For students</h3>
                            <p className="mt-2 text-sm leading-relaxed text-muted">
                                Review a topic, practice a tricky question, or return to a lesson before
                                your next assessment. Your study space is ready when you are.
                            </p>
                        </div>
                        <div className="playful-card p-6 sm:p-7">
                            <UsersThree size={28} weight="duotone" aria-hidden="true" className="mb-4 text-primary-dark" />
                            <h3 className="text-lg font-bold text-ink">For teachers</h3>
                            <p className="mt-2 text-sm leading-relaxed text-muted">
                                Follow your students&apos; progress and review their work to see where
                                a little extra guidance could help.
                            </p>
                        </div>
                    </div>
                </section>

                <section className="study-banner relative mt-14 overflow-hidden rounded-3xl px-6 py-10 sm:px-8">
                    <h2 className="relative text-3xl font-normal sm:text-4xl">You do not have to get it right the first time.</h2>
                    <p className="relative mt-4 max-w-2xl text-base leading-relaxed text-white/85">
                        Start with one lesson, practice a new idea, and try again when you need to.
                        There is always room for your next small step.
                    </p>
                    <Link href="/register" className="action-control relative mt-6 bg-accent text-ink shadow-card hover:brightness-105">
                        Start learning
                        <ArrowRight size={18} aria-hidden="true" />
                    </Link>
                </section>
            </div>
        </GuestLayout>
    );
}
