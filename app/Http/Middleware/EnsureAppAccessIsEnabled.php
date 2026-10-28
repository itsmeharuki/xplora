<?php

namespace App\Http\Middleware;

use Closure;
use Dotenv\Dotenv;
use Dotenv\Exception\ExceptionInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;
use SplFileObject;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppAccessIsEnabled
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up') || $this->accessIsEnabled()) {
            return $next($request);
        }

        $headers = ['Cache-Control' => 'no-store, private', 'Vary' => 'X-Inertia, Accept'];
        $message = 'Payment is required to access this application. Please contact developer Haruki to arrange payment and restore access.';

        if ($request->header('X-Inertia') === 'true') {
            $response = Inertia::location(route('welcome'));
            $response->headers->add($headers);

            return $response;
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_PAYMENT_REQUIRED, $headers);
        }

        return response()->view('app-access-disabled', ['message' => $message], Response::HTTP_PAYMENT_REQUIRED, $headers);
    }

    private function accessIsEnabled(): bool
    {
        $fallback = (bool) config('app_access.enabled', true);
        $environmentPath = app()->environmentFilePath();
        clearstatcache(true, $environmentPath);

        try {
            $environment = new SplFileObject($environmentPath, 'r');
        } catch (RuntimeException) {
            return $fallback;
        }

        $enabled = null;
        foreach ($environment as $line) {
            if (! is_string($line) || preg_match('/^\s*(?:export\s+)?XPLORA_APP_ENABLED\s*=/', $line) !== 1) {
                continue;
            }

            try {
                $value = Dotenv::parse($line)['XPLORA_APP_ENABLED'] ?? '';
            } catch (ExceptionInterface) {
                return false;
            }

            $enabled = in_array(strtolower(trim($value)), ['true', '(true)', '1'], true);
        }

        return $enabled ?? $fallback;
    }
}
