<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        Auth::user()?->forceFill(['last_login_at' => now()])->save();

        // Each role lands on its own home: students study, teachers review
        // their sections, administrators administer — never a learning
        // dashboard for the staff accounts.
        $user = Auth::user();
        $home = match (true) {
            $user?->isTeacher() => route('teacher.dashboard', absolute: false),
            $user?->isContentAdmin() => route('admin.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };

        return Redirect::intended($home);
    }

    /**
     * Destroy the authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
