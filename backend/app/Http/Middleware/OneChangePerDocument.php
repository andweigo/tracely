<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Two people changing the same document at once take turns, so the second sees what the first did. */
class OneChangePerDocument
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->route('id');
        if ($id === null || $request->isMethodSafe() || ! $request->is('api/v1/documents/*')) {
            return $next($request);
        }

        return Cache::lock("document:{$id}", 60)->block(15, fn () => $next($request));
    }
}
