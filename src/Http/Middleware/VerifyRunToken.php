<?php

namespace Yveskhalil556\Updater\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Yveskhalil556\Updater\Support\UpdateState;

/**
 * Step and rollback requests run outside the session (an update replaces
 * files, the session table, even the app key in the worst case). They prove
 * they come from the page that started the update with its one-time token.
 */
class VerifyRunToken
{
    public function __construct(protected UpdateState $state)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $expected = (string) $this->state->get('token', '');
        $given = (string) $request->header('X-Updater-Token', '');

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Invalid or expired update token. Reload the update page.'], 403);
        }

        return $next($request);
    }
}
