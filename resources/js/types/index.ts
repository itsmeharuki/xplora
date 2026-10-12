export type Role = 'student' | 'teacher' | 'content_admin' | 'system_admin';

export interface AuthUser {
    id: number;
    username: string;
    display_name: string | null;
    avatar?: string | null;
    role: Role;
    role_label: string;
    can_manage_content: boolean;
    can_manage_system: boolean;
    /** False for administrators: they write and check content, never take it. */
    can_take_quizzes: boolean;
}

export interface SharedProps {
    auth: { user: AuthUser | null };
    flash: { success?: string | null; error?: string | null; generation_id?: string | null };
    appName: string;
    [key: string]: unknown;
}

export type QuestionType = 'multiple_choice' | 'true_false' | 'numeric' | 'matching' | 'ordering';

export interface Choice {
    id: number;
    label: string;
    value: string;
}

export interface QuestionPayload {
    id: number;
    type: QuestionType;
    prompt: string;
    points: number;
    choices: Choice[];
    topic?: string;
}

export interface TermSummary {
    id: number;
    name: string;
    slug: string;
    description?: string | null;
    topic_count?: number;
    completed?: number;
    total?: number;
    total_topics?: number;
    percentage: number;
    has_assessment?: boolean;
}

export interface TopicSummary {
    id: number;
    title: string;
    slug: string;
    short_description?: string | null;
    estimated_minutes: number;
    position: number;
    started: boolean;
    completed: boolean;
    best_score: number;
    passing_score?: number | null;
    has_evaluation?: boolean;
    has_activity?: boolean;
}

export interface TopicProgressState {
    started: boolean;
    lesson_viewed: boolean;
    evaluation_completed: boolean;
    activity_completed: boolean;
    completed: boolean;
    best_score: number;
    activity_best_score: number;
    attempts_count: number;
}

export interface FeedbackItem {
    question_id: number;
    is_correct: boolean;
    points_earned: number;
    points_possible?: number;
    correct_answer: string;
    explanation: string | null;
}

export type GameRoundType = 'arithmetic' | 'numeric' | 'true_false' | 'multiple_choice';

export interface GameRound {
    index: number;
    type?: GameRoundType;
    prompt: string;
    options: (string | number)[];
}

export type Answers = Record<string, string | number | string[] | null>;
