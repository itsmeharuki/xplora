<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Section;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        $sections = Section::query()
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get(['id', 'grade_level', 'name']);

        return Inertia::render('Auth/Register', [
            'sections' => $sections->map(fn (Section $section) => [
                'id' => $section->id,
                'grade_level' => $section->grade_level,
                'name' => $section->name,
            ])->values(),
            'grades' => $sections->pluck('grade_level')->unique()->sort()->values(),
        ]);
    }

    /**
     * Submit a registration for administrator approval.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $request->save();

        return redirect()->route('login')->with(
            'success',
            'Registration submitted. Wait for an admin to accept your account before signing in.',
        );
    }
}
