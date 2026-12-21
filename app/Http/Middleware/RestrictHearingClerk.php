<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictHearingClerk
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role === 'panitera_pengganti') {
            if ($request->routeIs('admin.dashboard')) {
                return redirect()->route('admin.hearing-queue.index');
            }
            abort_unless($request->routeIs('admin.hearing-queue.*', 'admin.account*', 'admin.security*', 'admin.logout'), 403);
        }

        return $next($request);
    }
}
