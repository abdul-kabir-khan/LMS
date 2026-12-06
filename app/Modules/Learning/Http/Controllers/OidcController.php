<?php

declare(strict_types=1);

namespace App\Modules\Learning\Http\Controllers;

use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/**
 * OIDC Provider for Moodle Single Sign-On.
 *
 * Implements the OIDC authorization code flow with PKCE as described in
 * API_AND_INTEGRATION.md §4 - SSO Flow (OIDC, IMS as Provider).
 *
 * Requires:
 * - Authorization code + PKCE (S256) only; implicit and password grants disabled
 * - redirect_uri exact-match allowlist per environment
 * - ID token lifetime ≤ 15 min
 * - state mandatory; code single-use with 60 s validity
 * - sub is the immutable IMS user UUID; email is a convenience claim
 * - Scope openid profile email only
 */
final class OidcController extends Controller
{
    /**
     * Initiate the OIDC authorization flow.
     *
     * Redirects the Moodle browser to the IMS /oauth/authorize endpoint.
     * Sets up PKCE challenge/verifier and state parameter.
     */
    public function authorize(Request $request): RedirectResponse
    {
        $clientId = (string) config('freebuff.auth.client_id');
        $redirectUri = $this->getRedirectUri();
        $state = bin2hex(random_bytes(32));

        // RFC 7636: the verifier is 43-128 unreserved characters; S256 takes the
        // url-safe base64 of its SHA-256 digest without padding.
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        // Store the code verifier in the session for later exchange
        $request->session()->put('oidc_code_verifier', $codeVerifier);
        $request->session()->put('oidc_state', $state);

        // Build the authorize URL with PKCE and state
        $authorizeUrl = sprintf(
            '%s/oauth/authorize?response_type=code&client_id=%s&redirect_uri=%s&scope=openid+profile+email&state=%s&code_challenge=%s&code_challenge_method=S256',
            (string) config('freebuff.oidc.provider_url'),
            urlencode($clientId),
            urlencode($redirectUri),
            $state,
            $codeChallenge,
        );

        return redirect()->to($authorizeUrl);
    }

    /**
     * Exchange the authorization code for tokens.
     *
     * Called by Moodle after the user authenticates. Exchanges the code for
     * an ID token and access token, then creates/matches the Moodle user.
     */
    public function token(Request $request): JsonResponse
    {
        $code = (string) $request->input('code', '');
        $state = (string) $request->input('state', '');

        // Validate state matches our session
        $sessionState = $request->session()->get('oidc_state');

        if ($state === '' || $state !== $sessionState) {
            return response()->json([
                'error' => 'invalid_state',
                'detail' => 'State parameter mismatch',
            ], 400);
        }

        $codeVerifier = $request->session()->get('oidc_code_verifier');

        if (! is_string($codeVerifier)) {
            return response()->json([
                'error' => 'missing_code_verifier',
                'detail' => 'Code verifier not found in session',
            ], 400);
        }

        // Exchange code for tokens at the token endpoint
        $tokenResponse = $this->exchangeCodeForTokens($code, $codeVerifier);

        if (isset($tokenResponse['error'])) {
            return response()->json([
                'error' => $tokenResponse['error'],
                'detail' => $tokenResponse['error_description'] ?? 'Unknown token exchange error',
            ], 400);
        }

        $idToken = $tokenResponse['id_token'] ?? null;

        if (! is_string($idToken) || $idToken === '') {
            return response()->json([
                'error' => 'no_id_token',
                'detail' => 'No ID token received from token endpoint',
            ], 400);
        }

        // Decode the ID token to get user claims
        $claims = $this->decodeIdToken($idToken);

        // Create or match the Moodle user by idnumber (ims-{user_uuid})
        $moodleUserId = $this->upsertMoodleUser($claims);

        // Return success with user info for Moodle to continue the SSO flow
        return response()->json([
            'success' => true,
            'moodle_user_id' => $moodleUserId,
            'sub' => $claims['sub'] ?? null,
            'email' => $claims['email'] ?? null,
            'name' => $claims['name'] ?? null,
        ]);
    }

    /**
     * Exchange the authorization code for tokens at the provider token endpoint.
     *
     * @return array<string, mixed>
     */
    protected function exchangeCodeForTokens(string $code, string $codeVerifier): array
    {
        $clientId = (string) config('freebuff.auth.client_id');
        $clientSecret = (string) config('freebuff.auth.client_secret');
        $providerUrl = (string) config('freebuff.oidc.provider_url');
        $redirectUri = $this->getRedirectUri();

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $providerUrl.'/oauth/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code_verifier' => $codeVerifier,
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        $result = curl_exec($ch);
        curl_close($ch);

        if (! is_string($result)) {
            return [];
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($result, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Get the redirect URI for the OIDC flow.
     */
    protected function getRedirectUri(): string
    {
        return url('/oauth/token');
    }

    /**
     * Decode and validate the ID token.
     *
     * @return array<string, mixed>
     */
    protected function decodeIdToken(string $idToken): array
    {
        // In a production implementation, validate the token signature
        // and claims against the provider's public key.
        // For now, just decode the JWT payload.
        $parts = explode('.', $idToken);

        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Invalid ID token format');
        }

        // URL-safe base64 decode
        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);

        if (! is_string($payload)) {
            throw new \InvalidArgumentException('Invalid ID token payload');
        }

        /** @var array<string, mixed>|null $claims */
        $claims = json_decode($payload, true);

        return is_array($claims) ? $claims : [];
    }

    /**
     * Create or match a Moodle user by idnumber.
     *
     * The Moodle user's idnumber is set to `ims-{user_uuid}` (see API_AND_INTEGRATION.md §3.3).
     *
     * @param  array<string, mixed>  $claims
     */
    protected function upsertMoodleUser(array $claims): int
    {
        $email = $claims['email'] ?? null;
        $sub = $claims['sub'] ?? null;

        // Try to find the existing mapping for this IMS user first.
        $user = is_string($email)
            ? User::query()->where('email', $email)->first()
            : null;

        // `lrn_user_mappings.ims_student_id` holds a student id, not a user id
        // (docs §3.3), so the lookup goes through the student this user is.
        $student = $user === null ? null : Student::query()->where('user_id', $user->id)->first();

        if ($student !== null) {
            $existing = LrnUserMapping::byImsStudentId($student->id);

            if ($existing !== null) {
                return (int) $existing->moodle_user_id;
            }
        }

        if ($user === null) {
            // Create new user
            $user = User::create([
                'name' => is_string($claims['name'] ?? null) ? $claims['name'] : 'Unknown',
                'email' => is_string($email) ? $email : null,
                'password' => bcrypt(Str::random(32)), // Password never used; OIDC only
                'status' => 'active',
            ]);
        }

        // Create the Moodle user mapping. It is keyed by the student, the way
        // the outbox handlers read it back; a user with no student record yet
        // leaves that column empty rather than pointing at `users`.
        LrnUserMapping::create([
            'moodle_user_id' => (int) $user->id,
            'ims_student_id' => $student === null ? null : $student->id,
            'branch_id' => $student === null ? $user->branch_id : $student->branch_id,
            'sync_status' => 'succeeded',
        ]);

        return (int) $user->id;
    }
}
