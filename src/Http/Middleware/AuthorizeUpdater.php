<?php

namespace Yveskhalil556\Updater\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuthorizeUpdater
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Gate::forUser($request->user())->allows('manage-updates'), 403, 'You are not allowed to manage updates.');

        return $next($request);
    }
}
