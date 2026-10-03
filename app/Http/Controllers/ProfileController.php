<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ChangePasswordRequest;
use App\Http\Requests\Profile\ChangeUsernameRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Account settings for every role: profile, username and password.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Student/Profile', [
            'profile' => [
                'username' => $user->username,
                'display_name' => $user->display_name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'grade_level' => $user->grade_level,
                'section' => $user->section,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'member_since' => $user->created_at?->format('M Y'),
            ],
            'avatars' => config('xplora.avatars'),
        ]);
    }

    /**
     * Update profile details and avatar.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated())->save();

        return back()->with('success', 'Profile updated.');
    }

    /**
     * Change the account username (handle), confirmed with the password.
     */
    public function changeUsername(ChangeUsernameRequest $request): RedirectResponse
    {
        $request->user()->fill(['username' => $request->validated('username')])->save();

        return back()->with('success', 'Username changed to @'.$request->validated('username').'.');
    }

    /**
     * Change the account password.
     */
    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
        ])->save();

        return back()->with('success', 'Password updated.');
    }
}
