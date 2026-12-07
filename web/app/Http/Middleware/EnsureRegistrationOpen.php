<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Public sign-up can be closed (ALLOW_REGISTRATION=false), checked per request so route caching keeps working. */
class EnsureRegistrationOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('app.registration'), 404);

        return $next($request);
    }
}
