<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProjectToken
{
    /**
     * The API works with project tokens only, so $request->user() is always the project.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() instanceof Project, 403, 'A project API token is required.');

        return $next($request);
    }
}
