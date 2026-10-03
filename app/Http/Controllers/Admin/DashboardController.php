<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Question;
use App\Models\Term;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function show(Request $request): Response
    {
        $this->authorize('manage-content');

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'terms' => Term::count(),
                'published_topics' => Topic::published()->count(),
                'draft_topics' => Topic::where('status', 'draft')->count(),
                'questions' => Question::count(),
                'students' => User::where('role', 'student')->count(),
                'assessments' => Assessment::published()->count(),
            ],
            'recentActivity' => AuditLog::with('actor:id,username')
                ->latest()
                ->limit(8)
                ->get()
                ->map(fn ($log) => [
                    'action' => $log->action,
                    'actor' => $log->actor?->username ?: 'System',
                    'target' => $log->target_type,
                    'at' => $log->created_at?->toISOString(),
                ]),
        ]);
    }
}
