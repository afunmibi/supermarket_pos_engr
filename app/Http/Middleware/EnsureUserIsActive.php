<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a deactivated account locked out of every request, not just the login
 * screen.
 *
 * Sanctum tokens never expire in this app, so without this check a fired staff
 * member could keep selling, editing stock and reading reports with the token
 * still sitting in their browser. When a deactivated user is caught here their
 * tokens are revoked as well, so reactivating them later starts from a clean
 * slate (they simply log in again).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            $user->tokens()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Please contact the administrator.',
            ], 401);
        }

        return $next($request);
    }
}
