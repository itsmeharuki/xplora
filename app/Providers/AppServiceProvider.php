<?php

namespace App\Providers;

use App\Models\AssessmentAttempt;
use App\Models\EvaluationAttempt;
use App\Models\User;
use App\Policies\AttemptPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(EvaluationAttempt::class, AttemptPolicy::class, 'viewEvaluationAttempt');
        Gate::policy(AssessmentAttempt::class, AttemptPolicy::class, 'viewAssessmentAttempt');

        // Capabilities, not UI appearance: roles define what a user may do.
        Gate::define('manage-content', fn (User $user) => $user->isContentAdmin());
        Gate::define('manage-system', fn (User $user) => $user->isSystemAdmin());
    }
}
