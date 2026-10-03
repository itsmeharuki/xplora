<?php

return [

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
    | questions_per_topic controls how many questions a term assessment
    | pulls from each topic when an administrator builds it.
    |
    */

    'assessment' => [
        'questions_per_topic' => (int) env('XPLORA_ASSESSMENT_QUESTIONS_PER_TOPIC', 3),
        'allow_retries' => (bool) env('XPLORA_ASSESSMENT_ALLOW_RETRIES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Evaluation
    |--------------------------------------------------------------------------
    */

    'evaluation' => [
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
];
