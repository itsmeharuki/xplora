<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Paginated user list (system administrators only).
     */
    public function index(Request $request): Response
    {
        $this->authorize('manage-system');

        $users = User::query()
            ->withCount('topicProgress')
            ->when($request->query('search'), fn ($query, $search) => $query->where('username', 'like', '%'.$search.'%'))
            ->orderBy('username')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Admin/Users', [
            'users' => collect($users->items())->map(fn ($user) => [
                'id' => $user->id,
                'username' => $user->username,
                'display_name' => $user->display_name,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'topics_completed' => $user->topic_progress_count,
                'last_login_at' => $user->last_login_at?->toISOString(),
                'created_at' => $user->created_at?->format('M Y'),
            ]),
            'roles' => collect(Role::cases())->map(fn ($role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ]),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    /**
     * Change a user's role.
     */
    public function updateRole(Request $request, int $userId, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-system');

        $validated = $request->validate([
            'role' => ['required', 'in:'.implode(',', array_column(Role::cases(), 'value'))],
        ]);

        $user = User::findOrFail($userId);

        if ($user->id === $request->user()->id && $validated['role'] !== Role::SystemAdmin->value) {
            return back()->with('error', 'You cannot remove your own system administrator role.');
        }

        $previous = $user->role->value;
        $user->update(['role' => $validated['role']]);

        $audit->handle($request->user(), 'user.role_changed', 'user', $user->id, [
            'username' => $user->username,
            'from' => $previous,
            'to' => $validated['role'],
        ]);

        return back()->with('success', 'Role updated.');
    }
}
