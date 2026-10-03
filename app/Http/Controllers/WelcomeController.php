<?php

namespace App\Http\Controllers;

use App\Models\Term;
use App\Models\Topic;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    /**
     * Public landing page.
     */
    public function show(): Response
    {
        return Inertia::render('Welcome', [
            'stats' => [
                'terms' => Term::published()->count(),
                'topics' => Topic::published()->count(),
            ],
        ]);
    }
}
