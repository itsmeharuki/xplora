import { CaretLeft, Check, MagicWand, Sparkle, VideoCamera } from '@phosphor-icons/react';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select, Textarea } from '@/components/ui/FormField';
import AdminLayout from '@/layouts/AdminLayout';

interface TopicProps {
    id: number;
    title: string;
    slug: string;
    short_description: string | null;
    learning_objective: string | null;
    estimated_minutes: number;
    order: number;
    status: string;
    term_id: number;
}

interface QuestionProps {
    id: number;
    type: string;
    prompt: string;
    explanation: string | null;
    points: number;
    status: string;
    correct_answer: string | null;
    in_evaluation: boolean;
    choices: { id: number; label: string; value: string; is_correct: boolean }[];
}

export default function TopicEditor({
    topic,
    terms,
    lesson,
    activity,
    questions,
    evaluation,
}: {
    topic: TopicProps;
    terms: { id: number; name: string }[];
    lesson: {
        id: number;
        title: string;
        introduction: string | null;
        status: string;
        sections: { id: number; title: string | null; body: string }[];
        video: {
            title: string;
            url: string;
            duration_seconds: number;
            status: string;
            source: string;
            external_id: string | null;
            thumbnail_url: string | null;
            author: string | null;
        } | null;
    } | null;
    activity: {
        id: number;
        title: string;
        type: string;
        generator: string | null;
        generated_at: string | null;
        rounds: { type: string; prompt: string; options: (string | number)[]; answer: string | number }[];
    } | null;
    questions: QuestionProps[];
    evaluation: { id: number; title: string; passing_score: number; status: string; questions_count: number; generator: string | null; is_current: boolean };
}) {
    const topicForm = useForm({
        term_id: topic.term_id,
        title: topic.title,
        short_description: topic.short_description ?? '',
        learning_objective: topic.learning_objective ?? '',
        estimated_minutes: topic.estimated_minutes,
        order: topic.order,
        status: topic.status,
    });

    const lessonForm = useForm({
        title: lesson?.title ?? topic.title,
        introduction: lesson?.introduction ?? '',
        status: lesson?.status ?? topic.status,
        sections: (lesson?.sections ?? []).map((section) => ({
            title: section.title ?? '',
            body: section.body,
        })),
        video_title: lesson?.video?.title ?? '',
        video_url: lesson?.video?.url ?? '',
        video_duration_seconds: lesson?.video?.duration_seconds ?? 0,
        auto_video: lesson?.video?.source !== 'manual',
    });

    const evaluationForm = useForm({
        title: evaluation.title,
        passing_score: evaluation.passing_score,
        status: evaluation.status,
    });

    const questionForm = useForm({
        type: 'multiple_choice',
        prompt: '',
        explanation: '',
        points: 1,
        status: 'published',
        correct_answer: '',
        choices: [
            { label: '', value: '', is_correct: true },
            { label: '', value: '', is_correct: false },
            { label: '', value: '', is_correct: false },
            { label: '', value: '', is_correct: false },
        ],
        in_evaluation: true,
    });

    const [addingQuestion, setAddingQuestion] = useState(questions.length === 0);
    const [findingVideo, setFindingVideo] = useState(false);
    const [generatingGame, setGeneratingGame] = useState(false);
    const [generatingEvaluation, setGeneratingEvaluation] = useState(false);

    const syncVideo = (page: { props: Record<string, unknown> }) => {
        const updatedLesson = page.props.lesson as typeof lesson;
        lessonForm.setData((current) => ({
            ...current,
            video_title: updatedLesson?.video?.title ?? '',
            video_url: updatedLesson?.video?.url ?? '',
            video_duration_seconds: updatedLesson?.video?.duration_seconds ?? 0,
            auto_video: updatedLesson?.video?.source !== 'manual',
        }));
        lessonForm.clearErrors('video_url', 'video_duration_seconds');
    };

    const findVideo = () => {
        router.post(`/admin/topics/${topic.id}/video/discover`, {
            query: `${topicForm.data.title} ${topicForm.data.learning_objective}`.trim().slice(0, 120),
        }, {
            preserveScroll: true,
            onStart: () => setFindingVideo(true),
            onSuccess: (page) => {
                if (!(page.props.flash as { error?: string } | undefined)?.error) {
                    syncVideo(page);
                }
            },
            onFinish: () => setFindingVideo(false),
        });
    };

    const generateGame = () => {
        router.post(`/admin/topics/${topic.id}/activity/generate`, {
            title: topicForm.data.title,
            short_description: topicForm.data.short_description,
            learning_objective: topicForm.data.learning_objective,
            introduction: lessonForm.data.introduction,
            sections: lessonForm.data.sections,
        }, {
            preserveScroll: true,
            onStart: () => setGeneratingGame(true),
            onError: (errors) => {
                if (errors.title) {
                    topicForm.setError('title', errors.title);
                }
                if (errors.short_description) {
                    topicForm.setError('short_description', errors.short_description);
                }
                if (errors.learning_objective) {
                    topicForm.setError('learning_objective', errors.learning_objective);
                }
                if (errors.introduction) {
                    lessonForm.setError('introduction', errors.introduction);
                }
            },
            onFinish: () => setGeneratingGame(false),
        });
    };

    const setChoice = (index: number, patch: Partial<{ label: string; value: string; is_correct: boolean }>) => {
        questionForm.setData(
            'choices',
            questionForm.data.choices.map((choice, position) => (position === index ? { ...choice, ...patch } : choice)),
        );
    };

    const toggleEvaluation = (question: QuestionProps) => {
        router.put(
            `/admin/questions/${question.id}`,
            {
                type: question.type,
                prompt: question.prompt,
                explanation: question.explanation,
                points: question.points,
                status: question.status,
                correct_answer: question.correct_answer,
                in_evaluation: !question.in_evaluation,
                choices: question.choices.map((choice) => ({
                    label: choice.label,
                    value: choice.value,
                    is_correct: choice.is_correct,
                })),
            },
            { preserveScroll: true },
        );
    };

    const statusTone = (status: string) => (status === 'published' ? 'green' : status === 'archived' ? 'red' : 'gray');

    return (
        <AdminLayout title={`Edit: ${topic.title}`}>
            <div className="mb-4 flex flex-wrap items-center gap-3 text-sm text-muted">
                <a href="/admin/topics" className="inline-flex items-center gap-1 font-semibold text-primary-dark hover:underline">
                    <CaretLeft size={14} aria-hidden="true" /> Back to topics
                </a>
                <Badge tone={statusTone(topic.status)}>{topic.status}</Badge>
                <Badge tone="gray">{questions.length} questions</Badge>
            </div>

            {/* grid-cols-1 keeps the track max-content-proof below lg — an
                implicit auto track would grow to fit the widest card. */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <Card>
                    <CardTitle>Topic details</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            topicForm.put(`/admin/topics/${topic.id}`, { preserveScroll: true });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Select
                            label="Term"
                            value={topicForm.data.term_id}
                            onChange={(event) => topicForm.setData('term_id', Number(event.target.value))}
                            error={topicForm.errors.term_id}
                        >
                            {terms.map((term) => (
                                <option key={term.id} value={term.id}>
                                    {term.name}
                                </option>
                            ))}
                        </Select>
                        <Input
                            label="Title"
                            value={topicForm.data.title}
                            onChange={(event) => topicForm.setData('title', event.target.value)}
                            error={topicForm.errors.title}
                        />
                        <Textarea
                            label="Short description"
                            value={topicForm.data.short_description}
                            onChange={(event) => topicForm.setData('short_description', event.target.value)}
                            error={topicForm.errors.short_description}
                        />
                        <Textarea
                            label="Learning objective"
                            value={topicForm.data.learning_objective}
                            onChange={(event) => topicForm.setData('learning_objective', event.target.value)}
                            error={topicForm.errors.learning_objective}
                        />
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Input
                                label="Est. minutes"
                                type="number"
                                min={1}
                                value={topicForm.data.estimated_minutes}
                                onChange={(event) => topicForm.setData('estimated_minutes', Number(event.target.value))}
                                error={topicForm.errors.estimated_minutes}
                            />
                            <Input
                                label="Order"
                                type="number"
                                min={0}
                                value={topicForm.data.order}
                                onChange={(event) => topicForm.setData('order', Number(event.target.value))}
                                error={topicForm.errors.order}
                            />
                            <Select
                                label="Status"
                                value={topicForm.data.status}
                                onChange={(event) => topicForm.setData('status', event.target.value)}
                                error={topicForm.errors.status}
                            >
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </Select>
                        </div>
                        <Button type="submit" loading={topicForm.processing}>
                            Save topic
                        </Button>
                    </form>
                </Card>

                <Card>
                    <CardTitle>Lesson content</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            lessonForm.put(`/admin/topics/${topic.id}/lesson`, { preserveScroll: true, onSuccess: syncVideo });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Lesson title"
                            value={lessonForm.data.title}
                            onChange={(event) => lessonForm.setData('title', event.target.value)}
                            error={lessonForm.errors.title}
                        />
                        <Textarea
                            label="Introduction"
                            value={lessonForm.data.introduction}
                            onChange={(event) => lessonForm.setData('introduction', event.target.value)}
                            error={lessonForm.errors.introduction}
                        />
                        <Select
                            label="Status"
                            value={lessonForm.data.status}
                            onChange={(event) => lessonForm.setData('status', event.target.value)}
                        >
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="archived">Archived</option>
                        </Select>

                        <fieldset>
                            <legend className="mb-2 text-sm font-semibold text-ink">Sections (concept, example, try it)</legend>
                            <div className="space-y-3">
                                {lessonForm.data.sections.map((section, index) => (
                                    <div key={index} className="rounded-2xl border border-line p-3">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-bold uppercase text-muted">Section {index + 1}</span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    lessonForm.setData(
                                                        'sections',
                                                        lessonForm.data.sections.filter((_, position) => position !== index),
                                                    )
                                                }
                                                className="text-xs font-semibold text-red-600 hover:underline"
                                            >
                                                Remove
                                            </button>
                                        </div>
                                        <Input
                                            label="Title"
                                            className="mt-2"
                                            value={section.title}
                                            onChange={(event) =>
                                                lessonForm.setData(
                                                    'sections',
                                                    lessonForm.data.sections.map((current, position) =>
                                                        position === index ? { ...current, title: event.target.value } : current,
                                                    ),
                                                )
                                            }
                                        />
                                        <Textarea
                                            label="Content"
                                            className="mt-2"
                                            value={section.body}
                                            onChange={(event) =>
                                                lessonForm.setData(
                                                    'sections',
                                                    lessonForm.data.sections.map((current, position) =>
                                                        position === index ? { ...current, body: event.target.value } : current,
                                                    ),
                                                )
                                            }
                                            error={(lessonForm.errors as Record<string, string | undefined>)[`sections.${index}.body`]}
                                        />
                                    </div>
                                ))}
                            </div>
                            <Button
                                variant="secondary"
                                className="mt-3"
                                onClick={() =>
                                    lessonForm.setData('sections', [...lessonForm.data.sections, { title: '', body: '' }])
                                }
                            >
                                + Add section
                            </Button>
                        </fieldset>

                        <fieldset className="rounded-2xl bg-canvas p-3">
                            <legend className="px-1 text-sm font-semibold text-ink">Lesson video (optional)</legend>

                            {lesson?.video && (
                                <div className="mb-3 flex items-center gap-3 rounded-2xl border border-line bg-white p-3">
                                    {lesson.video.thumbnail_url ? (
                                        <img
                                            src={lesson.video.thumbnail_url}
                                            alt=""
                                            className="h-14 w-24 shrink-0 rounded-xl object-cover"
                                        />
                                    ) : (
                                        <span className="flex h-14 w-24 shrink-0 items-center justify-center rounded-xl bg-canvas text-muted">
                                            <VideoCamera size={20} />
                                        </span>
                                    )}
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-semibold text-ink">{lesson.video.title}</p>
                                        <p className="truncate text-xs text-muted">
                                            {lesson.video.author ?? 'YouTube'}
                                            {' · '}
                                            {lesson.video.source === 'auto' ? 'auto-discovered' : 'manual'}
                                        </p>
                                    </div>
                                </div>
                            )}

                            <Input
                                label="Video URL"
                                placeholder="https://www.youtube.com/watch?v=..."
                                value={lessonForm.data.video_url}
                                onChange={(event) => lessonForm.setData('video_url', event.target.value)}
                                error={lessonForm.errors.video_url}
                            />
                            <div className="mt-3 grid gap-4 sm:grid-cols-2">
                                <Input
                                    label="Video title"
                                    value={lessonForm.data.video_title}
                                    onChange={(event) => lessonForm.setData('video_title', event.target.value)}
                                />
                                <Input
                                    label="Duration (seconds)"
                                    type="number"
                                    min={0}
                                    value={lessonForm.data.video_duration_seconds}
                                    onChange={(event) =>
                                        lessonForm.setData('video_duration_seconds', Number(event.target.value))
                                    }
                                    error={lessonForm.errors.video_duration_seconds}
                                />
                            </div>

                            <div className="mt-3 flex flex-wrap items-center gap-3">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    loading={findingVideo}
                                    disabled={lessonForm.processing || generatingGame}
                                    onClick={findVideo}
                                >
                                    <VideoCamera size={16} weight="duotone" /> {findingVideo ? 'Finding video…' : 'Auto-find on YouTube'}
                                </Button>
                                <span className="text-xs text-muted">Searches YouTube on the server and embeds it in-app.</span>
                            </div>

                            <label className="mt-3 flex items-center gap-2 text-sm font-semibold text-ink">
                                <input
                                    type="checkbox"
                                    checked={lessonForm.data.auto_video}
                                    onChange={(event) => lessonForm.setData('auto_video', event.target.checked)}
                                />
                                Auto-find a YouTube video when no URL is given
                            </label>
                        </fieldset>

                        <Button type="submit" loading={lessonForm.processing} disabled={findingVideo || generatingGame}>
                            Save lesson
                        </Button>
                    </form>
                </Card>

                <Card>
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-2">
                            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-[#8a6d00]">
                                <Sparkle size={18} weight="duotone" />
                            </span>
                            <div>
                                <CardTitle>Practice game</CardTitle>
                                <p className="mt-1 text-sm text-muted">
                                    AI creates a varied, extended challenge from the current topic and lesson. No questions required.
                                </p>
                            </div>
                        </div>
                        <Button
                            variant="secondary"
                            loading={generatingGame}
                            disabled={findingVideo || lessonForm.processing}
                            onClick={generateGame}
                        >
                            <MagicWand size={16} weight="duotone" /> {generatingGame ? 'Generating…' : activity ? 'Regenerate' : 'Generate'}
                        </Button>
                    </div>

                    {activity ? (
                        <>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Badge tone="green">{activity.rounds.length} rounds</Badge>
                                <Badge tone="gray">{activity.generator === 'ai' ? 'AI generated' : 'Auto generated'}</Badge>
                            </div>
                            <ol className="mt-4 space-y-2 border-t border-line pt-4">
                                {activity.rounds.map((round, index) => (
                                    <li key={index} className="flex items-start justify-between gap-3 text-sm">
                                        <span className="text-ink">{round.prompt}</span>
                                        <span className="shrink-0 font-bold text-primary-dark">{String(round.answer)}</span>
                                    </li>
                                ))}
                            </ol>
                        </>
                    ) : (
                        <p className="mt-4 rounded-2xl bg-canvas px-4 py-3 text-sm text-muted">
                            No game yet. Enter a topic title and generate an AI challenge. Lesson content is optional.
                        </p>
                    )}
                </Card>

                <Card>
                    <CardTitle>Evaluation settings</CardTitle>
                    <p className="mt-2 text-sm text-muted">
                        Saving the topic or lesson automatically creates varied assessment questions. No manual questions needed.
                    </p>
                    <div className="mt-3 flex flex-wrap gap-2" aria-live="polite">
                        <Badge tone="green">{evaluation.questions_count} questions</Badge>
                        {evaluation.generator === 'ai' && <Badge tone="gray">AI generated</Badge>}
                        {!evaluation.is_current && <Badge tone="red">Save or regenerate to update questions</Badge>}
                    </div>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            evaluationForm.put(`/admin/topics/${topic.id}/evaluation`, { preserveScroll: true });
                        }}
                        className="mt-4 space-y-4"
                        noValidate
                    >
                        <Input
                            label="Title"
                            value={evaluationForm.data.title}
                            onChange={(event) => evaluationForm.setData('title', event.target.value)}
                            error={evaluationForm.errors.title}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input
                                label="Passing score (%)"
                                type="number"
                                min={0}
                                max={100}
                                value={evaluationForm.data.passing_score}
                                onChange={(event) => evaluationForm.setData('passing_score', Number(event.target.value))}
                                error={evaluationForm.errors.passing_score}
                            />
                            <Select
                                label="Status"
                                value={evaluationForm.data.status}
                                onChange={(event) => evaluationForm.setData('status', event.target.value)}
                            >
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </Select>
                        </div>
                        <Button type="submit" loading={evaluationForm.processing} disabled={generatingEvaluation}>
                            Save evaluation
                        </Button>
                        <Button
                            variant="secondary"
                            loading={generatingEvaluation}
                            disabled={evaluationForm.processing || topicForm.processing || lessonForm.processing || generatingGame || findingVideo}
                            onClick={() => router.put(`/admin/topics/${topic.id}/evaluation`, {
                                ...evaluationForm.data,
                                regenerate: true,
                            }, {
                                preserveScroll: true,
                                onStart: () => setGeneratingEvaluation(true),
                                onError: (errors) => evaluationForm.setError(errors),
                                onFinish: () => setGeneratingEvaluation(false),
                            })}
                        >
                            <MagicWand size={16} weight="duotone" /> {generatingEvaluation ? 'Generating questions…' : 'Regenerate questions'}
                        </Button>
                        <p className="text-xs text-muted">Regenerate uses the saved topic and lesson. Save your content changes first.</p>
                    </form>
                </Card>

                <Card>
                    <div className="flex items-center justify-between gap-3">
                        <CardTitle>Questions</CardTitle>
                        <Button variant="secondary" onClick={() => setAddingQuestion((value) => !value)}>
                            {addingQuestion ? 'Close' : '+ Add question'}
                        </Button>
                    </div>

                    {addingQuestion && (
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                questionForm.post(`/admin/topics/${topic.id}/questions`, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setAddingQuestion(false);
                                        questionForm.reset();
                                        questionForm.setData('prompt', '');
                                    },
                                });
                            }}
                            className="mt-4 space-y-4 rounded-2xl bg-canvas p-4 page-enter"
                            noValidate
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Select
                                    label="Type"
                                    value={questionForm.data.type}
                                    onChange={(event) => questionForm.setData('type', event.target.value)}
                                >
                                    <option value="multiple_choice">Multiple choice</option>
                                    <option value="true_false">True / False</option>
                                    <option value="numeric">Numeric answer</option>
                                </Select>
                                <Input
                                    label="Points"
                                    type="number"
                                    min={1}
                                    value={questionForm.data.points}
                                    onChange={(event) => questionForm.setData('points', Number(event.target.value))}
                                />
                            </div>

                            <Textarea
                                label="Prompt"
                                placeholder="Solve 2x + 4 = 10."
                                value={questionForm.data.prompt}
                                onChange={(event) => questionForm.setData('prompt', event.target.value)}
                                error={questionForm.errors.prompt}
                            />

                            {questionForm.data.type === 'multiple_choice' && (
                                <fieldset>
                                    <legend className="mb-2 text-sm font-semibold text-ink">
                                        Choices — mark the correct one
                                    </legend>
                                    <div className="space-y-2">
                                        {questionForm.data.choices.map((choice, index) => (
                                            <div key={index} className="flex items-center gap-2">
                                                <input
                                                    type="radio"
                                                    name="correct-choice"
                                                    aria-label={`Mark choice ${index + 1} correct`}
                                                    checked={choice.is_correct}
                                                    onChange={() =>
                                                        questionForm.setData(
                                                            'choices',
                                                            questionForm.data.choices.map((current, position) => ({
                                                                ...current,
                                                                is_correct: position === index,
                                                            })),
                                                        )
                                                    }
                                                />
                                                <input
                                                    aria-label={`Choice ${index + 1} text`}
                                                    className="w-full rounded-xl border border-line px-3 py-2 text-sm"
                                                    placeholder={`Choice ${index + 1}`}
                                                    value={choice.label}
                                                    onChange={(event) => setChoice(index, { label: event.target.value })}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    {questionForm.errors.choices && (
                                        <p role="alert" className="mt-1 text-sm font-medium text-red-600">
                                            {questionForm.errors.choices}
                                        </p>
                                    )}
                                </fieldset>
                            )}

                            {questionForm.data.type !== 'multiple_choice' && (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Input
                                        label="Correct answer"
                                        hint={
                                            questionForm.data.type === 'true_false'
                                                ? 'Enter true or false'
                                                : 'Enter the numeric answer'
                                        }
                                        value={questionForm.data.correct_answer}
                                        onChange={(event) => questionForm.setData('correct_answer', event.target.value)}
                                        error={questionForm.errors.correct_answer}
                                    />
                                    {questionForm.data.type === 'true_false' && (
                                        <Select
                                            label="Quick pick"
                                            value={questionForm.data.correct_answer}
                                            onChange={(event) => questionForm.setData('correct_answer', event.target.value)}
                                        >
                                            <option value="">Choose…</option>
                                            <option value="true">True</option>
                                            <option value="false">False</option>
                                        </Select>
                                    )}
                                </div>
                            )}

                            <Textarea
                                label="Explanation (shown after submission)"
                                value={questionForm.data.explanation}
                                onChange={(event) => questionForm.setData('explanation', event.target.value)}
                            />

                            <label className="flex items-center gap-2 text-sm font-semibold text-ink">
                                <input
                                    type="checkbox"
                                    checked={questionForm.data.in_evaluation}
                                    onChange={(event) => questionForm.setData('in_evaluation', event.target.checked)}
                                />
                                Include in this topic's evaluation
                            </label>

                            <div className="flex gap-3">
                                <Button type="submit" loading={questionForm.processing}>
                                    Save question
                                </Button>
                            </div>
                        </form>
                    )}

                    <ul className="mt-4 divide-y divide-line">
                        {questions.length === 0 && (
                            <li className="py-4 text-sm text-muted">No questions yet for this topic.</li>
                        )}
                        {questions.map((question) => (
                            <li key={question.id} className="py-3">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold text-ink">{question.prompt}</p>
                                        <p className="mt-0.5 text-xs text-muted">
                                            {question.type.replace('_', ' ')} · {question.points} pt
                                            {question.points === 1 ? '' : 's'} · {question.status}
                                            {question.choices.length > 0 &&
                                                ` · correct: ${question.choices.find((choice) => choice.is_correct)?.label ?? '—'}`}
                                            {!question.choices.length && question.correct_answer && ` · correct: ${question.correct_answer}`}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-3 text-xs">
                                        <button
                                            type="button"
                                            onClick={() => toggleEvaluation(question)}
                                            className={`inline-flex items-center gap-1 font-bold hover:underline ${question.in_evaluation ? 'text-primary-dark' : 'text-muted'}`}
                                        >
                                            {question.in_evaluation ? (
                                                <>
                                                    <Check size={14} aria-hidden="true" /> in evaluation
                                                </>
                                            ) : (
                                                'add to evaluation'
                                            )}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                if (window.confirm('Delete this question? Historical attempts keep their records.')) {
                                                    router.delete(`/admin/questions/${question.id}`, { preserveScroll: true });
                                                }
                                            }}
                                            className="font-semibold text-red-600 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </AdminLayout>
    );
}
