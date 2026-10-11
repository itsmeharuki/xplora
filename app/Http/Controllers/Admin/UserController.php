<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RecordAuditLog;
use App\Enums\ApprovalStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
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

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['all', ...array_column(ApprovalStatus::cases(), 'value')])],
            'search' => ['nullable', 'string', 'max:190'],
        ]);
        $status = $validated['status'] ?? 'all';
        $search = trim($validated['search'] ?? '');
        $managedUsers = User::query()->whereIn('role', [Role::Student->value, Role::Teacher->value]);
        $counts = (clone $managedUsers)
            ->selectRaw('approval_status, COUNT(*) as aggregate')
            ->groupBy('approval_status')
            ->pluck('aggregate', 'approval_status');

        $users = (clone $managedUsers)
            ->withCount('topicProgress')
            ->with('sections:id,grade_level,name')
            ->when($status !== 'all', fn ($query) => $query->where('approval_status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('username', 'like', '%'.$search.'%')
                ->orWhere('display_name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('role', 'like', '%'.$search.'%')))
            ->orderByRaw('CASE WHEN approval_status = ? THEN 0 ELSE 1 END', [ApprovalStatus::Pending->value])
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
                'approval_status' => $user->approval_status->value,
                'email' => $user->email,
                'id_number' => $user->id_number,
                'grade_level' => $user->grade_level,
                'section' => $user->section,
                'topics_completed' => $user->topic_progress_count,
                'sections' => $user->sections
                    ->map(fn (Section $section) => [
                        'id' => $section->id,
                        'grade_level' => $section->grade_level,
                        'name' => $section->name,
                    ])->values(),
                'last_login_at' => $user->last_login_at?->toISOString(),
                'created_at' => $user->created_at?->format('M j, Y'),
            ]),
            'roles' => collect(Role::cases())->map(fn ($role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ]),
            'filters' => ['search' => $search, 'status' => $status],
            'summary' => collect(ApprovalStatus::cases())->mapWithKeys(fn (ApprovalStatus $approval) => [
                $approval->value => (int) ($counts[$approval->value] ?? 0),
            ])->all(),
            'sections' => Section::orderBy('grade_level')->orderBy('name')->get()
                ->map(fn (Section $section) => [
                    'id' => $section->id,
                    'grade_level' => $section->grade_level,
                    'name' => $section->name,
                ])->values(),
            // Assignment lists every teacher, not just the ones on this page.
            'teachers' => User::query()
                ->where('role', Role::Teacher->value)
                ->where('approval_status', ApprovalStatus::Approved->value)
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
            'approval_status' => ApprovalStatus::Approved,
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
        abort_unless($user->isApproved(), 403, 'Accept the account before changing its role.');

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

    public function updateApproval(Request $request, int $userId, RecordAuditLog $audit): RedirectResponse
    {
        $this->authorize('manage-system');

        $validated = $request->validate([
            'approval_status' => ['required', Rule::in([
                ApprovalStatus::Approved->value,
                ApprovalStatus::Rejected->value,
            ])],
        ]);
        $status = ApprovalStatus::from($validated['approval_status']);

        $reviewed = DB::transaction(function () use ($request, $userId, $status, $audit): bool {
            $user = User::query()
                ->whereIn('role', [Role::Student->value, Role::Teacher->value])
                ->lockForUpdate()
                ->findOrFail($userId);

            if ($user->approval_status !== ApprovalStatus::Pending) {
                return false;
            }

            $user->update(['approval_status' => $status]);
            $audit->handle($request->user(), $status === ApprovalStatus::Approved ? 'user.registration_accepted' : 'user.registration_rejected', 'user', $user->id, [
                'username' => $user->username,
                'from' => ApprovalStatus::Pending->value,
                'to' => $status->value,
            ]);

            return true;
        });

        if (! $reviewed) {
            return back()->with('error', 'This registration has already been reviewed. Refresh the list.');
        }

        return back()->with('success', $status === ApprovalStatus::Approved
            ? 'Account accepted. The user can now sign in.'
            : 'Registration rejected. This account cannot sign in.');
    }
}
