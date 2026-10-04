import { useForm } from '@inertiajs/react';
import { CaretDown, EnvelopeSimple } from '@phosphor-icons/react';
import Button from '@/components/ui/Button';
import { Input, Textarea } from '@/components/ui/FormField';
import GuestLayout from '@/layouts/GuestLayout';

const departments = [
    { name: 'Curriculum', role: 'Instructional design', contact: 'curriculum@xplora.test' },
    { name: 'Platform', role: 'Engineering', contact: 'platform@xplora.test' },
    { name: 'Design', role: 'Product design', contact: 'design@xplora.test' },
];

const questions = [
    {
        label: 'How do I start learning?',
        answer:
            'Pick a term on the home page, work through the topics in order, and your progress is saved automatically.',
    },
    {
        label: 'Do I need an account to practice?',
        answer:
            'You can browse the terms, but you will need an account to save progress, take evaluations and play the mini-games.',
    },
    {
        label: 'How are my answers checked?',
        answer:
            'Everything is graded on the server. Your score and the explanations are saved to your profile so you can review them later.',
    },
    {
        label: 'Can I retake an evaluation?',
        answer:
            'Yes. Evaluations are designed to be retaken as many times as you need until the material sticks.',
    },
];

export default function Contact() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        subject: '',
        email: '',
        message: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/contact');
    };

    return (
        <GuestLayout>
            <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20">
                <div>
                    <p className="text-xs font-bold uppercase tracking-[0.2em] text-primary-dark">
                        Contact
                    </p>
                    <h1 className="mt-3 text-3xl font-bold leading-tight text-ink sm:text-4xl">
                        Get in touch with Xplora
                    </h1>
                </div>

                <p className="max-w-3xl text-base leading-relaxed text-muted">
                    Questions about a term, feedback on an evaluation, or just want to say hello? Drop a note
                    using the form below or write directly to the team.
                </p>

                <section className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {departments.map((department) => (
                        <div
                            key={department.name}
                            className="rounded-3xl border border-line bg-white p-6 shadow-card transition duration-200 hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-soft"
                        >
                            <div
                                aria-hidden="true"
                                className="mb-3 flex h-11 w-11 items-center justify-center rounded-2xl bg-primary-light text-primary-dark shadow-soft"
                            >
                                <EnvelopeSimple size={24} weight="bold" />
                            </div>
                            <h2 className="text-lg font-bold text-ink">{department.name}</h2>
                            <p className="mt-1 text-sm text-muted">{department.role}</p>
                            <a
                                href={`mailto:${department.contact}`}
                                className="mt-3 inline-flex items-center gap-2 text-sm font-semibold text-primary-dark hover:underline"
                            >
                                <EnvelopeSimple size={16} aria-hidden="true" />
                                {department.contact}
                            </a>
                        </div>
                    ))}
                </section>

                <section className="mt-10 rounded-3xl border border-line bg-white p-6 shadow-card sm:p-8">
                    <h2 className="text-xl font-bold text-ink">Send us a message</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted">
                        We usually reply within one working day. For press or partnership enquiries, please use
                        the work email.
                    </p>

                    <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input
                                className="sm:col-span-2"
                                label="Name"
                                name="name"
                                autoComplete="name"
                                placeholder="Your name"
                                value={data.name}
                                error={errors.name}
                                onChange={(event) => setData('name', event.target.value)}
                                required
                            />
                            <Input
                                className="sm:col-span-2"
                                label="Subject"
                                name="subject"
                                placeholder="What is this about?"
                                value={data.subject}
                                error={errors.subject}
                                onChange={(event) => setData('subject', event.target.value)}
                                required
                            />
                            <Input
                                className="sm:col-span-2"
                                label="Email"
                                name="email"
                                type="email"
                                autoComplete="email"
                                placeholder="you@example.com"
                                value={data.email}
                                error={errors.email}
                                onChange={(event) => setData('email', event.target.value)}
                                required
                            />
                            <Textarea
                                className="sm:col-span-2"
                                label="Message"
                                name="message"
                                rows={6}
                                placeholder="Tell us more..."
                                value={data.message}
                                error={errors.message}
                                onChange={(event) => setData('message', event.target.value)}
                                required
                            />
                        </div>

                        <Button type="submit" loading={processing} block className="min-h-12 text-[15px]">
                            Send message
                        </Button>
                    </form>
                </section>

                <section className="mt-10 grid gap-4 sm:grid-cols-2">
                    {questions.map((item) => (
                        <details
                            key={item.label}
                            className="group rounded-3xl border border-line bg-white shadow-card transition duration-200 open:border-primary/40"
                        >
                            <summary className="flex cursor-pointer items-center justify-between gap-3 px-5 py-4 text-sm font-bold text-ink open:text-primary-dark">
                                {item.label}
                                <span
                                    aria-hidden="true"
                                    className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-light text-primary-dark transition group-open:rotate-180"
                                >
                                    <CaretDown size={12} weight="bold" />
                                </span>
                            </summary>
                            <p className="px-5 pb-4 text-sm leading-relaxed text-muted">{item.answer}</p>
                        </details>
                    ))}
                </section>
            </div>
        </GuestLayout>
    );
}
