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

        // Every change is logged under the name of the person who created the token
        abort_if(
            !$request->isMethodSafe() && !$request->user()->currentAccessToken()->created_by,
            403,
            'The creator of this token no longer exists, create a new token to make changes.'
        );

        return $next($request);
    }
}
