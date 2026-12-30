<?php

namespace App\Http\Middleware;

use App\Services\GiteaAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGiteaAccess
{
    public function __construct(private GiteaAccess $access) {}

    public function handle(Request $request, Closure $next, string $mode = 'private'): Response
    {
        if ($mode === 'index' && $this->access->publicIndexAvailable()) {
            $response = $next($request);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }

        abort_unless($this->access->privateAccessAvailable(), 404);
        if (! $this->access->authorized($request)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Войдите в раздел Gitea.'], 401)->header('Cache-Control', 'no-store');
            }

            return redirect()->route('gitea.login')->header('Cache-Control', 'no-store');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
