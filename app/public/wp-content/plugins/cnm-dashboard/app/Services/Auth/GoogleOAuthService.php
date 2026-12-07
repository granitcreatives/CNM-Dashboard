<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Auth;

use WP_User;

/**
 * Google OAuth 2.0 Sign-In Service (Authorization Code + PKCE S256)
 *
 * Implements standard OAuth 2.0 Authorization Code flow with PKCE (RFC 7636 S256)
 * and cryptographic single-use state nonce stored in WordPress transient (600s TTL).
 * Fails closed when CNM_GOOGLE_OAUTH_CLIENT_ID / CNM_GOOGLE_OAUTH_CLIENT_SECRET
 * are unconfigured, when email is unverified, or when the linked account is disabled.
 */
class GoogleOAuthService
{
    public const AUTH_ENDPOINT     = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_ENDPOINT    = 'https://oauth2.googleapis.com/token';
    public const USERINFO_ENDPOINT = 'https://openidconnect.googleapis.com/v1/userinfo';
    public const STATE_TTL_SECONDS = 600;

    protected ?string $clientIdOverride;
    protected ?string $clientSecretOverride;
    protected ?string $redirectUriOverride;

    public function __construct(
        ?string $clientId = null,
        ?string $clientSecret = null,
        ?string $redirectUri = null
    ) {
        $this->clientIdOverride = $clientId;
        $this->clientSecretOverride = $clientSecret;
        $this->redirectUriOverride = $redirectUri;
    }

    /**
     * Return true only when both Google OAuth Client ID and Client Secret are configured.
     */
    public function isConfigured(): bool
    {
        return $this->getClientId() !== '' && $this->getClientSecret() !== '';
    }

    public function getClientId(): string
    {
        if ($this->clientIdOverride !== null) {
            return trim($this->clientIdOverride);
        }
        return $this->resolveConfig('CNM_GOOGLE_OAUTH_CLIENT_ID', 'cnm_google_oauth_client_id');
    }

    public function getClientSecret(): string
    {
        if ($this->clientSecretOverride !== null) {
            return trim($this->clientSecretOverride);
        }
        return $this->resolveConfig('CNM_GOOGLE_OAUTH_CLIENT_SECRET', 'cnm_google_oauth_client_secret');
    }

    public function getRedirectUri(): string
    {
        if ($this->redirectUriOverride !== null && trim($this->redirectUriOverride) !== '') {
            return trim($this->redirectUriOverride);
        }
        $configured = $this->resolveConfig('CNM_GOOGLE_OAUTH_REDIRECT_URI', 'cnm_google_oauth_redirect_uri');
        return $configured !== '' ? $configured : home_url('/auth/google/callback');
    }

    /**
     * Build the Google OAuth 2.0 Authorization URL with PKCE S256 and cryptographic state nonce.
     *
     * @return array{
     *     ok: bool,
     *     code?: string,
     *     message?: string,
     *     url?: string,
     *     state?: string,
     *     code_challenge?: string
     * }
     */
    public function buildAuthorizationUrl(string $redirectTo = ''): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok'      => false,
                'code'    => 'google_oauth_unconfigured',
                'message' => 'Google Sign-In is not configured on this environment yet. Please sign in with email or mobile OTP.',
            ];
        }

        $state = bin2hex(random_bytes(24));
        $codeVerifier = self::generateCodeVerifier();
        $codeChallenge = self::deriveCodeChallenge($codeVerifier);
        $safeRedirect = $redirectTo !== '' ? wp_validate_redirect($redirectTo, '') : '';

        set_transient(
            $this->stateTransientKey($state),
            [
                'code_verifier' => $codeVerifier,
                'redirect_to'   => $safeRedirect,
                'created_at'    => time(),
            ],
            self::STATE_TTL_SECONDS
        );

        $query = http_build_query([
            'client_id'             => $this->getClientId(),
            'redirect_uri'          => $this->getRedirectUri(),
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'state'                 => $state,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'access_type'           => 'online',
            'prompt'                => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);

        return [
            'ok'             => true,
            'url'            => self::AUTH_ENDPOINT . '?' . $query,
            'state'          => $state,
            'code_challenge' => $codeChallenge,
        ];
    }

    /**
     * Handle Google OAuth callback: validate single-use state, exchange PKCE code for token,
     * verify Google email ownership, enforce cnm_account_disabled fail-closed, and sign user in.
     *
     * @param string        $code       Authorization code from Google.
     * @param string        $state      State nonce returned by Google.
     * @param string        $errorParam Optional OAuth error parameter from Google.
     * @param callable|null $httpClient Optional injectable HTTP client for deterministic tests:
     *                                  fn(string $method, string $url, array $args): array{status: int, body: array}
     * @return array<string, mixed>
     */
    public function handleCallback(
        string $code,
        string $state,
        string $errorParam = '',
        ?callable $httpClient = null
    ): array {
        if (!$this->isConfigured()) {
            return [
                'ok'      => false,
                'code'    => 'google_oauth_unconfigured',
                'message' => 'Google Sign-In is not configured on this environment yet. Please sign in with email or mobile OTP.',
            ];
        }

        if (trim($errorParam) !== '') {
            return [
                'ok'      => false,
                'code'    => 'google_oauth_denied',
                'message' => 'Google Sign-In was cancelled or denied. Please try again or sign in with email.',
            ];
        }

        $code = trim($code);
        $state = trim($state);
        if ($code === '' || $state === '') {
            return [
                'ok'      => false,
                'code'    => 'google_oauth_invalid_request',
                'message' => 'Incomplete Google Sign-In response. Please try signing in again.',
            ];
        }

        // Single-use state validation (CSRF + replay protection)
        $stateKey = $this->stateTransientKey($state);
        $stateData = get_transient($stateKey);
        delete_transient($stateKey);

        if (!is_array($stateData) || empty($stateData['code_verifier'])) {
            return [
                'ok'      => false,
                'code'    => 'google_oauth_invalid_state',
                'message' => 'Your Google Sign-In session expired or could not be verified. Please try again.',
            ];
        }

        $codeVerifier = (string) $stateData['code_verifier'];
        $savedRedirect = (string) ($stateData['redirect_to'] ?? '');

        // Exchange authorization code + PKCE code_verifier for access token
        $tokenResp = $this->performHttpRequest(
            'POST',
            self::TOKEN_ENDPOINT,
            [
                'timeout' => 12,
                'body'    => [
                    'code'          => $code,
                    'client_id'     => $this->getClientId(),
                    'client_secret' => $this->getClientSecret(),
                    'redirect_uri'  => $this->getRedirectUri(),
                    'grant_type'    => 'authorization_code',
                    'code_verifier' => $codeVerifier,
                ],
            ],
            $httpClient
        );

        if (!$tokenResp['ok'] || empty($tokenResp['body']['access_token'])) {
            error_log('CNM Google OAuth: Token exchange failed (status ' . ($tokenResp['status'] ?? 0) . ').');
            return [
                'ok'      => false,
                'code'    => 'google_token_exchange_failed',
                'message' => 'Could not complete Google Sign-In right now. Please try again or use email sign-in.',
            ];
        }

        $accessToken = (string) $tokenResp['body']['access_token'];

        // Fetch verified user profile from Google OpenID Connect UserInfo endpoint
        $profileResp = $this->performHttpRequest(
            'GET',
            self::USERINFO_ENDPOINT,
            [
                'timeout' => 10,
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Accept'        => 'application/json',
                ],
            ],
            $httpClient
        );

        if (!$profileResp['ok'] || !is_array($profileResp['body'])) {
            error_log('CNM Google OAuth: UserInfo fetch failed (status ' . ($profileResp['status'] ?? 0) . ').');
            return [
                'ok'      => false,
                'code'    => 'google_profile_fetch_failed',
                'message' => 'Could not verify your Google profile. Please try again.',
            ];
        }

        $profile = $profileResp['body'];
        $email = isset($profile['email']) ? sanitize_email((string) $profile['email']) : '';
        $emailVerifiedRaw = $profile['email_verified'] ?? false;
        $emailVerified = ($emailVerifiedRaw === true || $emailVerifiedRaw === 1 || $emailVerifiedRaw === '1' || $emailVerifiedRaw === 'true');

        if ($email === '' || !is_email($email) || !$emailVerified) {
            return [
                'ok'      => false,
                'code'    => 'google_email_unverified',
                'message' => 'Your Google account must have a verified email address to sign in.',
            ];
        }

        $user = get_user_by('email', $email);
        if (!$user instanceof WP_User) {
            return [
                'ok'      => false,
                'code'    => 'google_account_not_found',
                'message' => 'No CNM account is registered with that Google email yet. Please create an account first or sign in with your registered email.',
            ];
        }

        // Enforce cnm_account_disabled fail-closed
        if (get_user_meta($user->ID, 'cnm_account_disabled', true)) {
            error_log('CNM Google OAuth - Blocked login for disabled user ID: ' . $user->ID);
            return [
                'ok'      => false,
                'code'    => 'account_disabled',
                'message' => 'Your account has been disabled. Please contact the administrator.',
            ];
        }

        if (!empty($profile['sub']) && is_scalar($profile['sub'])) {
            update_user_meta($user->ID, 'cnm_google_sub', sanitize_text_field((string) $profile['sub']));
        }

        wp_set_current_user($user->ID);
        if (!headers_sent()) {
            wp_set_auth_cookie($user->ID, false, is_ssl());
        }
        do_action('wp_login', $user->user_login, $user);

        $redirectUrl = MobileOtpAuthService::resolvePostLoginRedirect($user, $savedRedirect);

        return [
            'ok'           => true,
            'user_id'      => (int) $user->ID,
            'email'        => $email,
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * Generate an RFC 7636 URL-safe PKCE code_verifier (43 chars).
     */
    public static function generateCodeVerifier(): string
    {
        return self::base64UrlEncode(random_bytes(32));
    }

    /**
     * Derive the RFC 7636 S256 PKCE code_challenge from a code_verifier.
     */
    public static function deriveCodeChallenge(string $codeVerifier): string
    {
        return self::base64UrlEncode(hash('sha256', $codeVerifier, true));
    }

    protected static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /**
     * Execute HTTP request via injectable test client or WordPress HTTP API.
     *
     * @param array<string, mixed> $args
     * @return array{ok: bool, status: int, body: array<string, mixed>}
     */
    protected function performHttpRequest(string $method, string $url, array $args, ?callable $httpClient): array
    {
        if ($httpClient !== null) {
            $res = $httpClient($method, $url, $args);
            $status = (int) ($res['status'] ?? 0);
            $body = is_array($res['body'] ?? null) ? $res['body'] : [];
            return [
                'ok'     => ($status >= 200 && $status < 300),
                'status' => $status,
                'body'   => $body,
            ];
        }

        $wpResp = strtoupper($method) === 'POST'
            ? wp_remote_post($url, $args)
            : wp_remote_get($url, $args);

        if (is_wp_error($wpResp)) {
            return ['ok' => false, 'status' => 0, 'body' => []];
        }

        $status = (int) wp_remote_retrieve_response_code($wpResp);
        $decoded = json_decode((string) wp_remote_retrieve_body($wpResp), true);

        return [
            'ok'     => ($status >= 200 && $status < 300) && is_array($decoded),
            'status' => $status,
            'body'   => is_array($decoded) ? $decoded : [],
        ];
    }

    protected function stateTransientKey(string $state): string
    {
        return 'cnm_goauth_st_' . substr(hash('sha256', $state), 0, 28);
    }

    protected function resolveConfig(string $constName, string $optionName): string
    {
        if (defined($constName)) {
            $val = constant($constName);
            if (is_scalar($val) && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }
        $env = getenv($constName);
        if ($env !== false && trim((string) $env) !== '') {
            return trim((string) $env);
        }
        if (function_exists('get_option')) {
            $opt = get_option($optionName, '');
            if (is_scalar($opt) && trim((string) $opt) !== '') {
                return trim((string) $opt);
            }
        }
        return '';
    }
}
