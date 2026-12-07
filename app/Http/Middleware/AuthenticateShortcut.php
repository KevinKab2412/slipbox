<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateShortcut
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = $token === null ? null : User::query()->firstWhere('shortcut_token_hash', hash('sha256', $token));

        if ($user === null || ! $user->hasVerifiedEmail() || ! EnsureLoginEmailAllowed::allows($user->email)) {
            return response()->json(
                ['message' => 'Your Slipbox shortcut key is missing or invalid.'],
                401,
                ['WWW-Authenticate' => 'Bearer'],
            );
        }

        $request->setUserResolver(fn (): User => $user);

        return $next($request);
    }
}
