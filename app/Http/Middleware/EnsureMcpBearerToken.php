<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the agent holding the MCP bearer token act as the one Slipbox user it is set up for. That user must
 * still be allowed to sign in and have a verified email address, as the web app requires.
 */
class EnsureMcpBearerToken
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->authorizedUser($request);

        if ($user === null) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $request->setUserResolver(static fn (): User => $user);
        $auth = Auth::getFacadeRoot();
        $previousResolver = $auth->userResolver();
        $auth->resolveUsersUsing(static fn (): User => $user);

        try {
            return $next($request);
        } finally {
            $auth->resolveUsersUsing($previousResolver);
        }
    }

    private function authorizedUser(Request $request): ?User
    {
        $configuredToken = Config::string('services.mcp.bearer_token');
        $providedToken = $request->bearerToken();
        $email = Config::string('services.mcp.user_email');

        if ($configuredToken === '' || ! is_string($providedToken) || ! hash_equals($configuredToken, $providedToken)) {
            return null;
        }

        if (! EnsureLoginEmailAllowed::allows($email)) {
            return null;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();

        return $user !== null && $user->hasVerifiedEmail() ? $user : null;
    }
}
