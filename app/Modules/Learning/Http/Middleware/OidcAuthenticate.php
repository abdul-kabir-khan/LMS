<?php

declare(strict_types=1);

namespace App\Modules\Learning\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

final class OidcAuthenticate
{
    /**
     * Ensure the user has a valid OIDC session before accessing Moodle-protected routes.
     *
     * If no valid session exists, redirect to the IMS OIDC authorize endpoint.
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        // Check if the user is already authenticated via our system
        if (Auth::check() && ! Session::get('oidc_skip_auth')) {
            return $next($request);
        }

        // Check if we have a valid OIDC session (code verifier + state from earlier flow)
        $codeVerifier = Session::get('oidc_code_verifier');
        $state = Session::get('oidc_state');

        if ($codeVerifier === null || $state === null) {
            // No session - redirect to login / OIDC authorize
            $redirectUri = url('/oauth/token');
            $params = http_build_query([
                'response_type' => 'code',
                'client_id' => config('freebuff.auth.client_id'),
                'redirect_uri' => $redirectUri,
                'scope' => 'openid profile email',
                'state' => bin2hex(random_bytes(32)),
                'code_challenge_method' => 'S256',
            ]);

            $authorizeUrl = config('freebuff.oidc.provider_url').'/oauth/authorize?'.$params;

            return redirect()->away($authorizeUrl);
        }

        // We have partial session - proceed (the token exchange happened earlier)
        return $next($request);
    }
}
