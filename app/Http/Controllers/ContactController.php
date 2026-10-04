<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Contact');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        // No mailer wired up yet — log the enquiry so it is not lost.
        logger()->info('Contact form submission', $validated);

        return redirect()
            ->route('contact')
            ->with('success', 'Thanks! Your message has been sent — we usually reply within one working day.');
    }
}
