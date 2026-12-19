<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Technicians with a linked technician profile, or admins, may use /tech. */
class EnsureTechnician
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && ($user->isAdmin() || $user->technician), 403);

        return $next($request);
    }
}
