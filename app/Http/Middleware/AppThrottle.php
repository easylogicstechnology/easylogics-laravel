<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limit for the member-app API on the FILE cache (array while testing), so it never needs a
 * database "cache" table. Usage: AppThrottle::class . ':10,1' = 10 requests a minute per IP (+ login, if any).
 */
class AppThrottle
{
    public function handle(Request $request, Closure $next, string $max = '60', string $minutes = '1'): Response
    {
        $limiter = new RateLimiter(Cache::store(app()->environment('testing') ? 'array' : 'file'));
        // the limit is part of the key: a route with a group limit (120/min) AND its own limit (10/min) keeps two
        // separate counters - with one shared counter every request was counted twice and Pay Now, complaints,
        // gate passes and PDFs were refused (429) after half their limit
        $key = 'member-app|' . $max . '/' . $minutes . '|' . $request->route()?->uri() . '|' . $request->ip() . '|' . (optional($request->user())->id ?? '-');

        if ($limiter->tooManyAttempts($key, (int) $max)) {
            return response()->json(['message' => 'Too many tries. Please wait a minute and try again.'], 429,
                ['Retry-After' => $limiter->availableIn($key)]);
        }
        $limiter->hit($key, (int) $minutes * 60);

        return $next($request);
    }
}
