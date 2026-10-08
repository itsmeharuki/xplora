<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Paginated user list with the sections available for assignment
     * (system administrators only).
     */
    public function index(Request $request): Response
    {
        $this->authorize('manage-system');

        $users = User::query()
            ->withCount('topicProgress')
            ->with('sections:id,grade_level,name')
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($where) => $where
                ->where('username', 'like', '%'.$search.'%')
                ->orWhere('display_name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('role', 'like', '%'.$search.'%')))
            ->orderBy('username')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Admin/Users', [
            'users' => collect($users->items())->map(fn (User $user) => [
                'id' => $user->id,
                'username' => $user->username,
                'display_name' => $user->display_name,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'topics_completed' => $user->topic_progress_count,
                'sections' => $user->sections
                    ->map(fn (Section $section) => [
                        'id' => $section->id,
                        'grade_level' => $section->grade_level,
                        'name' => $section->name,
                    ])->values(),
                'last_login_at' => $user->last_login_at?->toISOString(),
                'created_at' => $user->created_at?->format('M Y'),
            ]),
            'roles' => collect(Role::cases())->map(fn ($role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ]),
            'filters' => ['search' => trim((string) $request->query('search', ''))],
            'sections' => Section::orderBy('grade_level')->orderBy('name')->get()
                ->map(fn (Section $section) => [
                    'id' => $section->id,
                    'grade_level' => $section->grade_level,
                    'name' => $section->name,
                ])->values(),
            // Assignment lists every teacher, not just the ones on this page.
            'teachers' => User::query()
                ->where('role', Role::Teacher->value)
                ->with('sections:id,grade_level,name')
                ->orderBy('username')
                ->get()
                ->map(fn (User $teacher) => [
                    'id' => $teacher->id,
                    'username' => $teacher->username,
                    'display_name' => $teacher->display_name,
                    'section_ids' => $teacher->sections->pluck('id')->all(),
                ])->values(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    /**
     * Create a teacher account. Students register themselves; administrators
     * create staff logins so the credentials can be handed out securely.
     */
    public function store(Request $request, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-system');

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:30', 'alpha_dash', 'unique:users,username'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $teacher = User::create([
            'username' => $validated['username'],
            'display_name' => $validated['display_name'] ?? null,
            'email' => $validated['email'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => Role::Teacher,
        ]);

        $audit->handle($request->user(), 'user.teacher_created', 'user', $teacher->id, [
            'username' => $teacher->username,
        ]);

        return back()->with('success', 'Teacher account created. Assign the sections they handle.');
    }

    /**
     * Give a teacher ownership of any number of sections. This is what
     * limits the teacher to only seeing the students in those sections.
     */
    public function updateSections(Request $request, int $userId, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-system');

        $user = User::findOrFail($userId);
        abort_unless($user->isTeacher(), 403, 'Only teachers are assigned sections.');

        $validated = $request->validate([
            'sections' => ['required', 'array'],
            'sections.*' => ['integer', 'exists:sections,id'],
        ]);

        $user->sections()->sync($validated['sections']);

        $audit->handle($request->user(), 'user.sections_assigned', 'user', $user->id, [
            'username' => $user->username,
            'sections' => $validated['sections'],
        ]);

        return back()->with('success', 'Sections updated.');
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
