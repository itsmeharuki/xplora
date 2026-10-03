<?php

/**
 * Reset the demo state the browser smoke test depends on, so each run
 * starts from the same place. Run with: php scripts/reset-demo.php
 */

use App\Models\EvaluationAttempt;
use App\Models\Term;
use App\Models\Topic;
use App\Models\TopicProgress;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$app->make(Kernel::class)->bootstrap();

$topic = Topic::where('slug', 'triangle-properties')->first();

if ($topic !== null) {
    TopicProgress::where('topic_id', $topic->id)->delete();
    EvaluationAttempt::where('topic_id', $topic->id)->delete();
}

// Leftover created by the admin UI step of previous runs.
Term::where('name', 'Browser UI Term')->delete();

// Account created by the registration step of previous runs.
User::where('username', 'uitest')->delete();

// Credentials/profile touched by the settings and password-reset smoke steps.
DB::table('password_reset_tokens')->delete();

$demoAccounts = [
    'admin' => ['email' => 'admin@xplora.test', 'display_name' => 'System Admin'],
    'content' => ['email' => 'content@xplora.test', 'display_name' => 'Content Admin'],
    'student' => [
        'email' => 'student@xplora.test',
        'display_name' => 'Demo Student',
        'grade_level' => 'Grade 10',
    ],
];

foreach ($demoAccounts as $username => $attributes) {
    // Locate by username or email: earlier runs may have renamed the handle.
    $user = User::where('username', $username)
        ->orWhere('email', $attributes['email'])
        ->first();

    $user?->forceFill(array_merge($attributes, [
        'username' => $username,
        'password' => Hash::make('password'),
        'avatar' => null,
        'section' => null,
    ]))->save();
}

echo 'reset done'.PHP_EOL;
