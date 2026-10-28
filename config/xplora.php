<?php

return [

    'documents' => [
        'use_ai' => (bool) env('XPLORA_DOCUMENTS_USE_AI', false),
        'max_bytes' => 5 * 1024 * 1024 * 1024,
        'chunk_bytes' => 1024 * 1024,
        'category_characters' => 20000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Video Limits
    |--------------------------------------------------------------------------
    |
    | Short videos only. Stored duration is validated when an administrator
    | saves a video, so the rule stays configurable instead of hard-coded
    | inside the frontend.
    |
    */

    'video' => [
        'max_duration_seconds' => (int) env('XPLORA_VIDEO_MAX_SECONDS', 179),
    ],

    /*
    |--------------------------------------------------------------------------
    | Topic Completion Rule
    |--------------------------------------------------------------------------
    |
    | A topic is marked complete when every required condition is satisfied.
    | Activities are only required when the topic actually has one.
    |
    */

    'completion' => [
        'require_lesson' => (bool) env('XPLORA_REQUIRE_LESSON', true),
        'require_evaluation' => (bool) env('XPLORA_REQUIRE_EVALUATION', true),
        'require_activity' => (bool) env('XPLORA_REQUIRE_ACTIVITY', true),
        'evaluation_must_pass' => (bool) env('XPLORA_EVALUATION_MUST_PASS', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mini-game defaults
    |--------------------------------------------------------------------------
    */

    'activity' => [
        'passing_percentage' => (int) env('XPLORA_ACTIVITY_PASSING_PERCENTAGE', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Assessment
    |--------------------------------------------------------------------------
    |
    | Final exams use twice the configured topic quiz question count.
    |
    */

    'grading' => ['quiz_weight' => (int) env('XPLORA_QUIZ_WEIGHT', 50)],

    'assessment' => [
        'allow_retries' => (bool) env('XPLORA_ASSESSMENT_ALLOW_RETRIES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Evaluation
    |--------------------------------------------------------------------------
    */

    'evaluation' => [
        'questions_per_topic' => max(10, min(20, (int) env('XPLORA_EVALUATION_QUESTIONS_PER_TOPIC', 20))),
        // 0 means unlimited attempts.
        'max_attempts' => (int) env('XPLORA_EVALUATION_MAX_ATTEMPTS', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Avatars
    |--------------------------------------------------------------------------
    |
    | Preset profile avatars (social-media style picker). Values are icon
    | keys rendered by the frontend icon set, so no emoji or arbitrary
    | content is stored in the database.
    |
    */

    'avatars' => [
        'rocket', 'star', 'lightning', 'fire',
        'palette', 'music-notes', 'game-controller', 'crown',
        'robot', 'alien', 'cat', 'dog',
        'butterfly', 'ghost', 'planet', 'trophy',
        'sparkle', 'compass', 'leaf', 'sun',
        'moon', 'heart', 'sword', 'magic-wand',
    ],

    /*
    |--------------------------------------------------------------------------
    | Lesson video discovery (YouTube)
    |--------------------------------------------------------------------------
    |
    | When a teacher publishes a lesson, Xplora can search YouTube and attach
    | a short, embeddable clip automatically. Everything is done server-side
    | and cached, so the browser never loads YouTube's page chrome and the
    | student never leaves the app.
    |
    */

    'youtube' => [
        'enabled' => (bool) env('XPLORA_YOUTUBE_ENABLED', true),
        'results' => (int) env('XPLORA_YOUTUBE_RESULTS', 10),
        'cache_minutes' => (int) env('XPLORA_YOUTUBE_CACHE_MINUTES', 720),
        'request_timeout' => (int) env('XPLORA_YOUTUBE_TIMEOUT', 15),
        // Clips longer than this are skipped when auto-selecting a video.
        'max_duration_seconds' => (int) env('XPLORA_YOUTUBE_MAX_SECONDS', 1500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dynamic content generation (AI)
    |--------------------------------------------------------------------------
    |
    | Xplora can ask an OpenAI-compatible chat model to turn a topic's own
    | content into a fresh set of mini-game rounds. Any provider that speaks
    | the /chat/completions shape works (OpenAI, Groq, OpenRouter, Together,
    | a local gateway, ...). When no key is configured the deterministic
    | rule-based generator is used instead, so the feature always works.
    |
    */

    'queue' => [
        'autostart' => (bool) env('XPLORA_QUEUE_AUTOSTART', false),
        'php_binary' => env('XPLORA_QUEUE_PHP_BINARY', PHP_BINARY),
    ],

    'ai' => [
        'verified_modules' => (bool) env('XPLORA_VERIFIED_MATH_MODULES', true),
        'pipeline' => (bool) env('XPLORA_AI_PIPELINE', true),
        'nvidia' => [
            'api_key' => env('NVIDIA_API_KEY'),
            'base_url' => 'https://integrate.api.nvidia.com/v1',
            'model' => env('XPLORA_NVIDIA_MODEL', 'nvidia/nemotron-3-super-120b-a12b'),
            'quiz_model' => env('XPLORA_NVIDIA_QUIZ_MODEL', 'nvidia/nemotron-3.5-lightning-30b-a3b'),
            'module_model' => env('XPLORA_NVIDIA_MODULE_MODEL', env('XPLORA_NVIDIA_QUIZ_MODEL', 'nvidia/nemotron-3.5-lightning-30b-a3b')),
            'module_fallback_models' => ['nvidia/nemotron-3.5-super-vl-120b-a12b', 'nvidia/nemotron-3-super-120b-a12b'],
            'fallback_after' => 15,
            'fallback_models' => ['nvidia/nemotron-3.5-lightning-30b-a3b'],
        ],
        'enabled' => (bool) env('XPLORA_AI_ENABLED', true),
        'base_url' => env('XPLORA_AI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('XPLORA_AI_API_KEY'),
        'model' => env('XPLORA_AI_MODEL', 'gpt-4o-mini'),
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', (string) env('XPLORA_AI_FALLBACK_MODELS', ''))))),
        'max_attempts' => (int) env('XPLORA_AI_MAX_ATTEMPTS', 8),
        'quiz_batch_size' => (int) env('XPLORA_AI_QUIZ_BATCH_SIZE', 5),
        'quiz_concurrency' => (int) env('XPLORA_AI_QUIZ_CONCURRENCY', 2),
        'research' => ['enabled' => (bool) env('XPLORA_RESEARCH_ENABLED', true)],
        'total_timeout' => (int) env('XPLORA_AI_TOTAL_TIMEOUT', 90),
        'pipeline_timeout' => (int) env('XPLORA_AI_PIPELINE_TIMEOUT', 150),
        'timeout' => (int) env('XPLORA_AI_TIMEOUT', 30),
        // Number of game rounds generated per topic.
        'rounds' => max(10, min(20, (int) env('XPLORA_AI_ROUNDS', 10))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Student notebook
    |--------------------------------------------------------------------------
    |
    | Students can keep one hand-drawn notebook page per topic. Drawings are
    | stored as PNG data URLs; the limit below keeps payloads reasonable.
    |
    */

    'notes' => [
        'max_bytes' => (int) env('XPLORA_NOTE_MAX_BYTES', 2_000_000),
    ],
];
