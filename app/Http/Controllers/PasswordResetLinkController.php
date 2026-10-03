<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the forgot-password form.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    /**
     * Send a reset link. The response is always the same so account
     * existence is never revealed.
     */
    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $broker = Password::broker();

        $account = $broker->getUser($request->only('email'));

        if ($account !== null) {
            $broker->sendResetLink($request->only('email'));
            event(new PasswordResetLinkSent($account));
        }

        return back()->with('success', 'If that email matches an account, a password reset link is on its way.');
    }
}
