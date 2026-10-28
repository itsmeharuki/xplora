import { CaretLeft, CaretRight, MagicWand, Sparkle, VideoCamera } from '@phosphor-icons/react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import GenerationStatus from '@/components/GenerationStatus';
import QuestionPreview from '@/components/QuestionPreview';
import ManualQuizEditor from '@/components/ManualQuizEditor';
import ManualGameEditor, { type ManualGames } from '@/components/ManualGameEditor';
import Pagination from '@/components/ui/Pagination';
import ExpandableText from '@/components/ui/ExpandableText';
import useContentGeneration from '@/lib/useContentGeneration';
import type { SharedProps } from '@/types';
import Badge from '@/components/ui/Badge';
import Button from '@/components/ui/Button';
import Card, { CardTitle } from '@/components/ui/Card';
import { Input, Select, Textarea } from '@/components/ui/FormField';
import AdminLayout from '@/layouts/AdminLayout';
import useModuleSync from '@/lib/useModuleSync';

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
    generation_id?: string | null;
    authoring_mode: 'ai' | 'manual';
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

const editorSections = [
    { id: 'overview', label: 'Overview' },
    { id: 'lesson', label: 'Lesson' },
    { id: 'practice', label: 'Practice game' },
    { id: 'assessment', label: 'Assessment' },
] as const;

type EditorSection = typeof editorSections[number]['id'];

function TopicPageNavigation({ current, onPage, footer = false }: {
    current: number;
    onPage: (index: number) => void;
    footer?: boolean;
}) {
    return (
        <nav aria-label={footer ? 'Topic editor pages footer' : 'Topic editor pages'} className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-sm text-muted" aria-live={footer ? undefined : 'polite'}>Step <span className="font-semibold tabular-nums text-ink">{current + 1} of {editorSections.length}</span> · {editorSections[current].label}</p>
            <div className="flex w-full gap-2 sm:w-auto">
                <Button variant="secondary" disabled={current === 0} onClick={() => onPage(current - 1)} className="flex-1 sm:flex-none"><CaretLeft size={16} aria-hidden="true" /> Previous</Button>
                <Button disabled={current === editorSections.length - 1} onClick={() => onPage(current + 1)} className="flex-1 sm:flex-none">Next <CaretRight size={16} aria-hidden="true" /></Button>
            </div>
        </nav>
    );
}

export default function TopicEditor({
    topic,
    terms,
    lesson,
    activity,
    questions,
    evaluation,
    research,
    document,
    document_formats,
    document_max_bytes,
    document_categories,
}: {
    topic: TopicProps;
    research: { status: string | null; sources: { title: string; url: string }[] };
    document_formats: string[];
    document_max_bytes: number;
    document_categories: { id: number; title: string; status: string }[];
    document: { name: string; status: string; error: string | null; generation_id?: string; auto_publish?: boolean } | null;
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
        mini_games: ManualGames;
        rounds: { type: string; prompt: string; options: (string | number)[]; answer: string | number }[];
    } | null;
    questions: QuestionProps[];
    evaluation: { id: number; title: string; passing_score: number; status: string; questions_count: number; generator: string | null; is_current: boolean };
}) {
    const manual = topic.authoring_mode === 'manual';
    const assessmentForm = useForm({ title: evaluation.title, passing_score: String(evaluation.passing_score), status: evaluation.status });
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
        auto_video: !manual && lesson?.video?.source !== 'manual',
    });

    const [findingVideo, setFindingVideo] = useState(false);
    const [generatingGame, setGeneratingGame] = useState(false);
    const [activeSection, setActiveSection] = useState<EditorSection>('overview');
    const workspaceHeading = useRef<HTMLHeadingElement>(null);
    const focusNextSection = useRef(false);
    const currentSection = editorSections.findIndex((section) => section.id === activeSection);
    const changeSection = (index: number) => {
        const section = editorSections[index];
        if (!section || section.id === activeSection) return;
        focusNextSection.current = true;
        setActiveSection(section.id);
    };
    useEffect(() => {
        if (!focusNextSection.current) return;
        focusNextSection.current = false;
        workspaceHeading.current?.focus({ preventScroll: true });
        workspaceHeading.current?.scrollIntoView({ block: 'start', behavior: 'instant' });
    }, [activeSection]);
    const [gamePage, setGamePage] = useState(1);
    const [categoryPage, setCategoryPage] = useState(1);
    const [lessonPage, setLessonPage] = useState(1);
    const lessonLastPage = Math.max(1, Math.ceil((lesson?.sections.length ?? 0) / 3));
    const currentLessonPage = Math.min(lessonPage, lessonLastPage);
    const quizQuestions = questions.filter((question) => question.in_evaluation);
    const gameLastPage = Math.max(1, Math.ceil((activity?.rounds.length ?? 0) / 5));
    const currentGamePage = Math.min(gamePage, gameLastPage);
    const categoryLastPage = Math.max(1, Math.ceil(document_categories.length / 6));
    const currentCategoryPage = Math.min(categoryPage, categoryLastPage);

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

    const { auth, flash, errors } = usePage<SharedProps>().props;
    const moduleSync = useModuleSync(topic.id, !!document?.auto_publish && document.status !== 'failed', () => {
        router.reload({ only: ['topic', 'document', 'document_categories', 'activity', 'questions', 'evaluation', 'lesson'] });
    });
    const generation = useContentGeneration(`editor:${auth.user?.id}:${topic.id}`, () => {
        setFindingVideo(false);
        setGeneratingGame(false);
        router.reload({ only: ['topic', 'document', 'document_categories', 'activity', 'questions', 'evaluation', 'lesson'], onSuccess: syncVideo });
    });
    useEffect(() => {
        if (flash.generation_id) generation.watch(flash.generation_id);
    }, [flash.generation_id, generation.watch]);
    useEffect(() => {
        if (topic.generation_id) generation.watch(topic.generation_id);
    }, [topic.generation_id, generation.watch]);
    useEffect(() => {
        if (!generation.busy) {
            setFindingVideo(false);
            setGeneratingGame(false);
        }
    }, [generation.busy]);
    const findVideo = () => {
        setFindingVideo(true);
        void generation.run(`/generation/topics/${topic.id}/video`);
    };
    const generateGame = () => {
        setGeneratingGame(true);
        void generation.run(`/generation/topics/${topic.id}/activity`, {
            title: topicForm.data.title,
            short_description: topicForm.data.short_description,
            learning_objective: topicForm.data.learning_objective,
            introduction: lessonForm.data.introduction,
            sections: lessonForm.data.sections,
        });
    };

    const statusTone = (status: string) => (status === 'published' ? 'green' : status === 'archived' ? 'red' : 'gray');

    return (
        <AdminLayout title="Edit topic">
            {generation.busy && <GenerationStatus status={generation.status} progress={generation.progress} elapsedSeconds={generation.elapsedSeconds} label="Preparing topic content…" message={generation.message} />}
            {generation.error && <p role="alert" className="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{generation.error} Update and save the topic from Overview to retry.</p>}
            <div className="mb-4 flex flex-wrap items-center gap-3 text-sm text-muted">
                <Link href="/admin/topics" className="inline-flex items-center gap-1 font-semibold text-primary-dark hover:underline">
                    <CaretLeft size={14} aria-hidden="true" /> Back to topics
                </Link>
                <Badge tone={statusTone(topic.status)}>{topic.status}</Badge>
                <Badge tone="gray">{quizQuestions.length} quiz questions</Badge>
                {manual && <Badge tone="gray">Manual input</Badge>}
                {manual && <Button variant="secondary" disabled={topicForm.processing || lessonForm.processing} onClick={() => router.patch(`/admin/topics/${topic.id}/status`, { status: topic.status === 'published' ? 'draft' : 'published' }, { preserveScroll: true })}>{topic.status === 'published' ? 'Unpublish topic' : 'Publish topic'}</Button>}
            </div>
            {manual && <p className="mb-4 rounded-xl bg-primary-light p-4 text-sm text-primary-dark">Save your lesson, 10–20 quiz questions, 10–20 flashcards, and 10–20 matching pairs, then publish the topic. You can return to drafts at any time.</p>}
            {manual && errors.status && <p role="alert" className="mb-4 rounded-xl bg-red-50 p-4 text-sm text-red-700">{errors.status}</p>}

            <div className="mb-6 rounded-2xl border border-line bg-white p-5 sm:p-6">
                <p className="text-xs font-semibold uppercase tracking-wider text-primary-dark">Topic workspace</p>
                <h2 ref={workspaceHeading} tabIndex={-1} className="mt-2 scroll-mt-24 rounded text-xl font-semibold text-ink focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary [overflow-wrap:anywhere]">{topic.title}</h2>
                <p className="mt-2 text-sm leading-relaxed text-muted">Use Previous and Next to review one section at a time, or jump directly to a section below.</p>
                <nav aria-label="Topic sections" className="mt-5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                    {editorSections.map((section, index) => (
                        <button key={section.id} type="button" aria-pressed={activeSection === section.id} aria-controls={`topic-${section.id}`} onClick={() => changeSection(index)} className={`min-h-11 rounded-xl px-4 py-2 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary ${activeSection === section.id ? 'bg-primary-dark text-white' : 'bg-canvas text-muted hover:bg-primary-light hover:text-primary-dark'}`}>{index + 1}. {section.label}</button>
                    ))}
                </nav>
                <div className="mt-5 border-t border-line pt-4"><TopicPageNavigation current={currentSection} onPage={changeSection} /></div>
            </div>
            {activeSection !== 'overview' && moduleSync.busy && <p role="status" className="mb-4 rounded-xl bg-primary-light p-4 text-sm text-primary-dark">Module sync in progress: {moduleSync.state?.progress ?? 0}%. Open Overview to check progress or pause.</p>}
            {activeSection !== 'overview' && moduleSync.error && <p role="alert" className="mb-4 rounded-xl bg-red-50 p-4 text-sm text-red-700">{moduleSync.error} Open Overview to retry sync.</p>}
            <div className="space-y-6">
                {research && <Card hidden={activeSection !== 'lesson' || !research.status}>
                    <CardTitle>Math references</CardTitle>
                    {research.sources.length > 0 ? <>
                        <p className="mt-2 text-sm text-muted">These pages were retrieved to support the generated explanations and examples.</p>
                        <ul className="mt-4 space-y-3">{research.sources.map((source) => <li key={source.url}><a href={source.url} target="_blank" rel="noopener noreferrer" className="text-sm font-semibold text-primary-dark underline [overflow-wrap:anywhere]">{source.title}</a></li>)}</ul>
                    </> : <p className="mt-2 text-sm text-muted">{research.status === 'unavailable' ? 'No relevant web references were available during generation. This content was generated from the topic and description.' : 'This lesson uses its original curriculum source.'}</p>}
                </Card>}
                {document && <Card id="topic-overview" hidden={activeSection !== 'overview'}>
                    <CardTitle>Document lesson</CardTitle>
                    <p className="mt-2 text-sm text-muted [overflow-wrap:anywhere]">{document.name}</p>
                    <details className="mt-4" open={moduleSync.busy || !!moduleSync.error || topic.status !== 'published' || !activity || evaluation.questions_count === 0}>
                        <summary className="cursor-pointer text-sm font-semibold text-primary-dark">{topic.status === 'published' ? 'Manage module sync' : 'Prepare module content'}</summary>
                    <form className="mt-4 space-y-3 rounded-xl border border-line bg-canvas p-4" onSubmit={(event) => { event.preventDefault(); void moduleSync.start(); }} aria-label="Sync module">
                        <p className="font-semibold text-ink">Sync module</p>
                        <p role="status" className="text-sm text-muted">{moduleSync.state?.message ?? 'Read the module and automatically prepare its assessment, games, and related video.'}</p>
                        {moduleSync.state && <progress className="h-2 w-full accent-primary" aria-label="Module sync progress" value={moduleSync.state.progress} max={100} />}
                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" loading={moduleSync.busy} disabled={generation.busy}>{moduleSync.error ? 'Retry sync' : moduleSync.state?.status === 'completed' ? 'Check sync status' : 'Sync module'}</Button>
                            {moduleSync.busy && <Button type="button" variant="secondary" onClick={moduleSync.pause}>Pause sync</Button>}
                            {moduleSync.state && <span className="text-sm tabular-nums text-muted">{moduleSync.state.progress}% complete</span>}
                        </div>
                        {moduleSync.error && <p role="alert" className="text-sm text-red-700">{moduleSync.error}</p>}
                        {moduleSync.state?.video_status === 'ready' && <p className="text-sm text-primary-dark">Related YouTube video ready.</p>}
                        {moduleSync.state?.video_status === 'unavailable' && <p className="text-sm text-muted">The lesson and activities are ready. No suitable YouTube video was found; retry video search in Lesson.</p>}
                        <p className="text-xs text-muted">Keep this page open while syncing. You can pause and return later; completed steps are saved.</p>
                        <details><summary className="cursor-pointer text-sm font-semibold text-primary-dark">Category sync progress</summary><div className="mt-3 max-h-64 space-y-2 overflow-y-auto">{moduleSync.state?.categories.map((category, index) => <div key={category.id} className="flex flex-wrap justify-between gap-2 border-t border-line pt-2 text-sm"><span className="font-medium text-ink">{index + 1}. {category.title}</span><span className="text-muted">Assessment: {category.questions}/{category.required} · Game: {category.game_ready ? 'Ready' : 'Pending'}</span></div>)}</div></details>
                    </form>
                    </details>
                    {document.error && <p role="alert" className="mt-4 text-sm text-red-700">{document.error}</p>}
                    {document.status === 'ready' && <>
                        <p className="mt-3 text-sm text-muted">{document.auto_publish ? 'This module will publish automatically when every category has its lesson, assessment, and minigame ready. ' : topic.status === 'published' ? 'This module is ready for students. ' : 'This module is currently unpublished. '}Students must complete all three; the term exam is generated automatically once their entire section completes every topic.</p>
                        {document_categories.length > 1 && <div className="mt-5 border-t border-line pt-5" aria-label="Document categories">
                            <h3 className="text-sm font-semibold text-ink">Module categories</h3>
                            <div className="mt-3 grid gap-2 sm:grid-cols-2">
                                {document_categories.slice((currentCategoryPage - 1) * 6, currentCategoryPage * 6).map((category, index) => <Link key={category.id} href={`/admin/topics/${category.id}/edit`} className={`flex min-w-0 items-start justify-between gap-3 rounded-xl border p-3 text-sm transition hover:bg-primary-light ${category.id === topic.id ? 'border-primary bg-primary-light' : 'border-line'}`} aria-current={category.id === topic.id ? 'page' : undefined}>
                                    <span className="min-w-0 font-medium text-ink [overflow-wrap:anywhere]">{(currentCategoryPage - 1) * 6 + index + 1}. {category.title}</span>
                                    <Badge tone={statusTone(category.status)}>{category.status}</Badge>
                                </Link>)}
                            </div>
                            <Pagination current={currentCategoryPage} last={categoryLastPage} total={document_categories.length} noun="categories" onPage={setCategoryPage} />
                        </div>}
                        {errors.status && <p role="alert" className="mt-3 text-sm text-red-700">{errors.status}</p>}
                        <div className="mt-4 flex flex-wrap items-center gap-3">
                            {!document.auto_publish && <Button type="button" onClick={() => router.patch(`/admin/topics/${topic.id}/status`, { status: topic.status === 'published' ? 'draft' : 'published' }, { preserveScroll: true })}>
                                {topic.status === 'published' ? 'Unpublish lesson' : 'Publish lesson'}
                            </Button>}
                            <Badge tone="gray">{topic.estimated_minutes} minute lesson</Badge>
                        </div>
                    </>}
                </Card>}
                {!document && <><Card id="topic-overview" hidden={activeSection !== 'overview'}>
                    <CardTitle>Math topic details</CardTitle>
                    <p className="mt-2 text-sm text-muted">{manual ? 'Describe the math topic and learning goals. Add your content in Lesson, Practice, and Assessment, then publish when complete.' : 'Describe the math concepts, grade level, and skills to cover. Saving generates related lessons, minigames, and an assessment.'}</p>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            topicForm.transform((data) => ({ ...data, status: manual ? topic.status : data.status, background: !manual }));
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
                            label="Description"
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
                            {!manual && <Select
                                label="Status"
                                value={topicForm.data.status}
                                onChange={(event) => topicForm.setData('status', event.target.value)}
                                error={topicForm.errors.status}
                            >
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                                <option value="archived">Archived</option>
                            </Select>}
                            {manual && <div><p className="text-sm font-semibold text-ink">Status</p><Badge tone={statusTone(topic.status)}>{topic.status}</Badge></div>}
                        </div>
                        <Button type="submit" loading={topicForm.processing} disabled={generation.busy}>
                            {manual ? 'Save topic details' : 'Save and generate math content'}
                        </Button>
                    </form>
                </Card>

                <Card id="topic-lesson" hidden={activeSection !== 'lesson'}>
                    <CardTitle>Lesson content</CardTitle>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            lessonForm.transform((data) => ({ ...data, background: !manual }));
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
                        {!manual && <Select
                            label="Status"
                            value={lessonForm.data.status}
                            onChange={(event) => lessonForm.setData('status', event.target.value)}
                        >
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="archived">Archived</option>
                        </Select>}
                        {manual && <p className="text-sm text-muted">The lesson follows the topic’s published or draft status.</p>}

                        <fieldset>
                            <legend className="mb-2 text-sm font-semibold text-ink">Sections (concept, example, try it)</legend>
                            {lessonForm.errors.sections && <p role="alert" className="mb-3 text-sm text-red-600">{lessonForm.errors.sections}</p>}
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
                                    disabled={generation.busy || lessonForm.processing}
                                    onClick={findVideo}
                                >
                                    <VideoCamera size={16} weight="duotone" /> {findingVideo ? 'Finding video…' : 'Auto-find on YouTube'}
                                </Button>
                                <span className="text-xs text-muted">Searches YouTube on the server and embeds it in-app.</span>
                            </div>

                            {!manual && <label className="mt-3 flex items-center gap-2 text-sm font-semibold text-ink">
                                <input
                                    type="checkbox"
                                    checked={lessonForm.data.auto_video}
                                    onChange={(event) => lessonForm.setData('auto_video', event.target.checked)}
                                />
                                Auto-find a YouTube video when no URL is given
                            </label>}
                        </fieldset>

                        <Button type="submit" loading={lessonForm.processing} disabled={generation.busy}>
                            Save lesson
                        </Button>
                    </form>
                </Card>
                </>}
                {document && <Card id="topic-lesson" hidden={activeSection !== 'lesson'}>
                    <CardTitle>Lesson preview</CardTitle>
                    <p className="mt-2 text-sm text-muted">Review three sections at a time. Expand a section, then use Read more to see its full text.</p>
                    {lesson?.introduction && <ExpandableText className="mt-4" text={lesson.introduction} label="lesson introduction" textClassName="text-ink" />}
                    <div className="mt-5 space-y-3">
                        {lesson?.sections.slice((currentLessonPage - 1) * 3, currentLessonPage * 3).map((section, index) => <details key={section.id} className="rounded-xl border border-line p-4" open={lesson.sections.length === 1}>
                            <summary className="cursor-pointer text-sm font-semibold text-ink [overflow-wrap:anywhere]">{section.title || `Section ${(currentLessonPage - 1) * 3 + index + 1}`}</summary>
                            <ExpandableText className="mt-4" text={section.body} label={section.title || `section ${(currentLessonPage - 1) * 3 + index + 1}`} textClassName="leading-7 text-ink" />
                        </details>)}
                        {!lesson?.sections.length && <p className="rounded-xl bg-canvas p-4 text-sm text-muted">Your lesson will appear here after the module is synced.</p>}
                    </div>
                    {!!lesson?.sections.length && <Pagination current={currentLessonPage} last={lessonLastPage} total={lesson.sections.length} noun="sections" onPage={setLessonPage} />}
                    {lesson?.video && <a href={lesson.video.url} target="_blank" rel="noreferrer" className="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-primary-dark hover:underline"><VideoCamera size={18} /> Watch related lesson video</a>}
                    {!lesson?.video && <Button className="mt-5" variant="secondary" loading={findingVideo} disabled={generation.busy || moduleSync.busy} onClick={findVideo}><VideoCamera size={18} /> Find related video</Button>}
                </Card>}
                <Card id="topic-practice" hidden={activeSection !== 'practice'}>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex items-start gap-2">
                            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-[#8a6d00]">
                                <Sparkle size={18} weight="duotone" />
                            </span>
                            <div>
                                <CardTitle>Practice game</CardTitle>
                                <p className="mt-1 text-sm text-muted">
                                    Practice rounds prepared from this topic. Review the prompts and expand answers when needed.
                                </p>
                            </div>
                        </div>
                        {!document && !manual && <Button
                            variant="secondary"
                            loading={generatingGame}
                            disabled={generation.busy || lessonForm.processing || topicForm.processing}
                            onClick={generateGame}
                        >
                            <MagicWand size={16} weight="duotone" /> {generatingGame ? 'Generating…' : activity ? 'Regenerate' : 'Generate'}
                        </Button>}
                    </div>

                    {activity ? (
                        <>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Badge tone="green">{activity.rounds.length} rounds</Badge>
                                <Badge tone="gray">{activity.generator === 'manual' ? 'Manually authored' : activity.generator === 'ai' ? 'AI generated' : 'Auto generated'}</Badge>
                            </div>
                            <ol start={(currentGamePage - 1) * 5 + 1} className="mt-5 space-y-3" aria-label="Practice rounds">
                                {activity.rounds.slice((currentGamePage - 1) * 5, currentGamePage * 5).map((round, index) => (
                                    <li key={`${activity.id}-${currentGamePage}-${index}`} className="rounded-xl border border-line p-4 text-sm">
                                        <p className="mb-2 text-xs font-semibold text-muted">Round {(currentGamePage - 1) * 5 + index + 1} · {round.type.replaceAll('_', ' ')}</p>
                                        <ExpandableText text={round.prompt} label="practice prompt" textClassName="font-semibold text-ink" />
                                        <details className="mt-3"><summary className="w-fit cursor-pointer font-semibold text-primary-dark">View answer</summary><ExpandableText className="mt-2 rounded-lg bg-primary-light p-3" text={String(round.answer)} label="practice answer" textClassName="text-primary-dark" /></details>
                                    </li>
                                ))}
                            </ol>
                            <Pagination current={currentGamePage} last={gameLastPage} total={activity.rounds.length} noun="rounds" onPage={setGamePage} />
                        </>
                    ) : (
                        <p className="mt-4 rounded-2xl bg-canvas px-4 py-3 text-sm text-muted">
                            {manual ? 'Add your flashcards and matching pairs below.' : document ? 'Practice rounds will appear after module sync finishes.' : 'No game yet. Save your topic and lesson, then generate a practice game.'}
                        </p>
                    )}
                    {manual && <ManualGameEditor topicId={topic.id} title={activity?.title ?? `${topic.title} challenge`} games={activity?.mini_games} />}
                </Card>

                <Card id="topic-assessment" hidden={activeSection !== 'assessment'}>
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <CardTitle>Topic assessment</CardTitle>
                            <p className="mt-2 text-sm text-muted [overflow-wrap:anywhere]">{evaluation.title}</p>
                        </div>
                        <Badge tone={statusTone(evaluation.status)}>{evaluation.status}</Badge>
                    </div>
                    <p className="mt-3 text-sm leading-relaxed text-muted">{manual ? 'Write your own math questions and explanations below.' : document ? 'Quiz questions are prepared automatically during module sync.' : 'Saving the topic or lesson automatically prepares this quiz.'} Review five questions at a time; answers and explanations stay collapsed until you open them.</p>
                    <dl className="mt-5 grid grid-cols-2 gap-3 rounded-xl bg-canvas p-4 sm:grid-cols-3">
                        <div><dt className="text-xs text-muted">Questions</dt><dd className="mt-1 font-semibold text-ink">{evaluation.questions_count}</dd></div>
                        <div><dt className="text-xs text-muted">Passing score</dt><dd className="mt-1 font-semibold text-ink">{evaluation.passing_score}%</dd></div>
                        <div><dt className="text-xs text-muted">Preparation</dt><dd className="mt-1 font-semibold text-primary-dark">{manual ? 'Manual' : 'Automatic'}</dd></div>
                    </dl>
                    <form className="mt-5 flex flex-col items-start gap-3 sm:flex-row sm:items-end" onSubmit={(event) => {
                        event.preventDefault();
                        assessmentForm.put(`/admin/topics/${topic.id}/evaluation`, { preserveScroll: true });
                    }}>
                        <Input id="evaluation-passing-score" label="Passing score (%)" type="number" min={0} max={100} step={1} required
                            className="sm:max-w-64" value={assessmentForm.data.passing_score}
                            onChange={(event) => assessmentForm.setData('passing_score', event.target.value)} error={assessmentForm.errors.passing_score} />
                        <Button type="submit" loading={assessmentForm.processing}>Save passing score</Button>
                        {assessmentForm.recentlySuccessful && <p role="status" className="text-sm font-semibold text-primary-dark">Passing score saved.</p>}
                    </form>
                    {!evaluation.is_current && <p role="status" className="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{document ? 'Sync the module from Overview to update this assessment.' : 'Save your topic or lesson to update this assessment.'}</p>}
                    {manual && <ManualQuizEditor topicId={topic.id} status={topic.status} questions={quizQuestions} />}
                    <div className="mt-6">
                        <QuestionPreview key={evaluation.id} questions={quizQuestions.map((question) => ({ ...question, answer: question.choices.find((choice) => choice.is_correct)?.label ?? question.correct_answer }))} />
                    </div>
                </Card>
            </div>
            <div className="mt-6 rounded-2xl border border-line bg-white p-4 sm:p-5"><TopicPageNavigation current={currentSection} onPage={changeSection} footer /></div>
        </AdminLayout>
    );
}
