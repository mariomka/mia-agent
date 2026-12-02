<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictOAuthGrantTypes
{
    private const array GRANT_TYPES = ['authorization_code', 'refresh_token'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isSupportedGrant = in_array($request->input('grant_type'), self::GRANT_TYPES, strict: true);

        if (! $isSupportedGrant) {
            return new JsonResponse([
                'error' => 'unsupported_grant_type',
                'error_description' => 'The authorization grant type is not supported by the authorization server.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return $next($request);
    }
}
