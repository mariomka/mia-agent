<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireS256CodeChallenge
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // league/oauth2-server also accepts plain PKCE, and defaults to it when the method is missing.
        $isS256 = $request->query('code_challenge_method') === 'S256';

        if (! $isS256) {
            return new JsonResponse([
                'error' => 'invalid_request',
                'error_description' => 'The code_challenge_method parameter must be S256.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return $next($request);
    }
}
