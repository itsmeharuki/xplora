<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template used for the initial visit. The parent default
     * (resources/views/app.blade.php) is exactly what Xplora uses.
     */

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Share the common props available to every page.
     *
     * Only non-sensitive display data is shared with the frontend.
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'username' => $user->username,
                    'display_name' => $user->display_name,
                    'avatar' => $user->avatar,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'can_manage_content' => $user->isContentAdmin(),
                    'can_manage_system' => $user->isSystemAdmin(),
                    'can_take_quizzes' => $user->canTakeQuizzes(),
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'generation_id' => $request->session()->get('generation_id'),
            ],
            'appName' => config('app.name'),
        ];
    }
}
