<?php

declare(strict_types=1);
// @oagen-ignore-file
// This file is hand-maintained. Session management (sealed cookies, JWT
// validation, JWKS) is client-side logic that cannot be generated from the
// OpenAPI spec.
// Covers: H04 (session_cookie_object), H05 (session_cookie_inline),
//         H06 (session_cookie_raw_seal), H07 (auth_response_session_sealing),
//         H13 (jwks_helper).

namespace WorkOS;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class SessionManager
{
    /**
     * In-memory JWKS cache, keyed by base URL override and client ID. Values are
     * `['keys' => array, 'fetched_at' => int]`. Cache lives for the
     * lifetime of the SessionManager instance and is bypassed when a
     * token's `kid` isn't found, so key rotation still resolves quickly.
     * A cooldown ({@see JWKS_KID_MISS_COOLDOWN_SECONDS}) limits the rate of
     * this bypass.
     *
     * @var array<string, array{keys: array, fetched_at: int}>
     */
    private array $jwksCache = [];

    /**
     * Time of the last JWKS refetch that a `kid` miss started, keyed by
     * client ID.
     *
     * @var array<string, int>
     */
    private array $jwksKidMissRefetchedAt = [];

    /**
     * JWKS cache TTL in seconds. WorkOS rotates signing keys on the order
     * of weeks, so a few minutes is plenty to absorb traffic spikes
     * without making session checks dependent on a live JWKS round-trip.
     */
    private const JWKS_CACHE_TTL_SECONDS = 300;

    private const DEFAULT_BASE_URL = 'https://api.workos.com/';

    /**
     * Minimum number of seconds between two JWKS refetches that a `kid`
     * miss starts for one client ID. As a result, tokens with an unknown
     * `kid` cannot cause a JWKS request on each call.
     */
    private const JWKS_KID_MISS_COOLDOWN_SECONDS = 30;

    public function __construct(
        private readonly HttpClient $client,
    ) {
    }

    // -- H06: Raw seal/unseal helpers --

    /**
     * Encrypt a data array into a sealed string using symmetric encryption.
     *
     * @param array $data The data to seal.
     * @param string $key The base64-encoded encryption key (must be 32 bytes decoded).
     * @return string The sealed (encrypted) string.
     */
    public static function sealData(array $data, string $key): string
    {
        $keyBytes = base64_decode($key);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = json_encode($data, JSON_UNESCAPED_SLASHES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $keyBytes);

        return base64_encode($nonce . $ciphertext);
    }

    /**
     * Decrypt a sealed string back to a data array.
     *
     * @param string $sealedData The sealed (encrypted) string.
     * @param string $key The base64-encoded encryption key.
     * @return array The decrypted data.
     * @throws \InvalidArgumentException If decryption fails.
     */
    public static function unsealData(string $sealedData, string $key): array
    {
        $keyBytes = base64_decode($key);
        $decoded = base64_decode($sealedData, true);

        if ($decoded === false) {
            throw new \InvalidArgumentException('Invalid sealed data: base64 decode failed');
        }

        $nonceLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if (strlen($decoded) < $nonceLength) {
            throw new \InvalidArgumentException('Invalid sealed data: too short');
        }

        $nonce = substr($decoded, 0, $nonceLength);
        $ciphertext = substr($decoded, $nonceLength);

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $keyBytes);
        if ($plaintext === false) {
            throw new \InvalidArgumentException('Decryption failed: invalid key or corrupted data');
        }

        return json_decode($plaintext, true);
    }

    // -- H07: Auth response session sealing --

    /**
     * Seal session data from an authentication response into a cookie-safe string.
     *
     * @param string $accessToken The access token from the auth response.
     * @param string $refreshToken The refresh token from the auth response.
     * @param string $cookiePassword The encryption key (base64-encoded, 32 bytes decoded).
     * @param array|null $user The user data from the auth response. (Optional)
     * @param array|null $impersonator The impersonator data, if present. (Optional)
     * @return string A sealed session string suitable for storing in a cookie.
     */
    public static function sealSessionFromAuthResponse(
        string $accessToken,
        string $refreshToken,
        string $cookiePassword,
        ?array $user = null,
        ?array $impersonator = null,
    ): string {
        $sessionData = [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
        ];
        if ($user !== null) {
            $sessionData['user'] = $user;
        }
        if ($impersonator !== null) {
            $sessionData['impersonator'] = $impersonator;
        }

        return self::sealData($sessionData, $cookiePassword);
    }

    // -- H04: Session cookie object --

    /**
     * Authenticate a sealed session cookie by unsealing and validating the JWT.
     *
     * Returns an associative array with 'authenticated' => true and session claims
     * on success, or 'authenticated' => false and a 'reason' on failure.
     *
     * @param string $sessionData The sealed session cookie value.
     * @param string $cookiePassword The encryption key.
     * @param string $clientId The WorkOS client ID (for JWKS URL).
     * @param string $baseUrl The WorkOS API base URL. Defaults to 'https://api.workos.com/'.
     * @param string|array<string>|null $issuer Expected `iss` claim (one issuer or a list of
     *   accepted issuers). When null, the issuer is not validated.
     * @return array Authentication result.
     */
    public function authenticate(
        string $sessionData,
        string $cookiePassword,
        string $clientId,
        string $baseUrl = 'https://api.workos.com/',
        string|array|null $issuer = null,
    ): array {
        if (empty($sessionData)) {
            return [
                'authenticated' => false,
                'reason' => 'no_session_cookie_provided',
            ];
        }

        try {
            $session = self::unsealData($sessionData, $cookiePassword);
        } catch (\Exception $e) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_session_cookie',
            ];
        }

        if (empty($session['access_token'])) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_session_cookie',
            ];
        }

        // Each error of the token check gives the same failure. This includes
        // an error of the JWT library that is not an exception.
        try {
            $decoded = $this->decodeAccessToken(
                $session['access_token'],
                $clientId,
                $issuer,
                // The default is the client's own base URL; only an explicit
                // override needs to reach the JWKS fetch.
                $baseUrl !== self::DEFAULT_BASE_URL ? $baseUrl : null,
            );
        } catch (\Throwable) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_jwt',
            ];
        }

        if (!self::isUserAccessToken($decoded)) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_jwt',
            ];
        }

        return [
            'authenticated' => true,
            'session_id' => $decoded['sid'],
            'organization_id' => $decoded['org_id'] ?? null,
            'role' => $decoded['role'] ?? null,
            'roles' => $decoded['roles'] ?? null,
            'permissions' => $decoded['permissions'] ?? null,
            'entitlements' => $decoded['entitlements'] ?? null,
            'user' => $session['user'] ?? null,
            'impersonator' => $session['impersonator'] ?? null,
            'feature_flags' => $decoded['feature_flags'] ?? null,
        ];
    }

    // -- H05: Session cookie inline convenience methods --

    /**
     * Refresh a sealed session by exchanging the refresh token.
     *
     * @param string $sessionData The sealed session cookie value.
     * @param string $cookiePassword The encryption key.
     * @param string $clientId The WorkOS client ID.
     * @param string|null $organizationId Optional organization to scope the refresh to.
     * @return array Refresh result with 'authenticated', 'sealed_session', and claims.
     */
    public function refresh(
        string $sessionData,
        string $cookiePassword,
        string $clientId,
        ?string $organizationId = null,
    ): array {
        try {
            $session = self::unsealData($sessionData, $cookiePassword);
        } catch (\Exception $e) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_session_cookie',
            ];
        }

        if (empty($session['refresh_token']) || empty($session['user'])) {
            return [
                'authenticated' => false,
                'reason' => 'invalid_session_cookie',
            ];
        }

        try {
            $body = [
                'grant_type' => 'refresh_token',
                'client_id' => $clientId,
                'client_secret' => $this->client->requireApiKey(),
                'refresh_token' => $session['refresh_token'],
                'session' => [
                    'seal_session' => true,
                    'cookie_password' => $cookiePassword,
                ],
            ];
            if ($organizationId !== null) {
                $body['organization_id'] = $organizationId;
            }

            $authResponse = $this->client->request(
                method: 'POST',
                path: 'user_management/authenticate',
                body: $body,
            );

            return [
                'authenticated' => true,
                'sealed_session' => $authResponse['sealed_session'],
                'session_id' => $authResponse['sid'] ?? null,
                'user' => $authResponse['user'] ?? null,
                'impersonator' => $authResponse['impersonator'] ?? null,
            ];
        } catch (\Exception $e) {
            return [
                'authenticated' => false,
                'reason' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get the logout URL for a session.
     *
     * @param string $sessionData The sealed session cookie value.
     * @param string $cookiePassword The encryption key.
     * @param string $clientId The WorkOS client ID.
     * @param string|null $returnTo Optional URL to redirect to after logout.
     * @param string $baseUrl The WorkOS API base URL.
     * @param string|array<string>|null $issuer Expected `iss` claim; see {@see authenticate()}.
     * @return string The logout URL.
     * @throws \InvalidArgumentException If the session cannot be authenticated.
     */
    public function getLogoutUrl(
        string $sessionData,
        string $cookiePassword,
        string $clientId,
        ?string $returnTo = null,
        string $baseUrl = 'https://api.workos.com/',
        string|array|null $issuer = null,
    ): string {
        $authResult = $this->authenticate($sessionData, $cookiePassword, $clientId, $baseUrl, $issuer);

        if (!$authResult['authenticated']) {
            throw new \InvalidArgumentException(
                "Failed to extract session ID for logout URL: {$authResult['reason']}"
            );
        }

        $query = ['session_id' => $authResult['session_id']];
        if ($returnTo !== null) {
            $query['return_to'] = $returnTo;
        }

        return rtrim($baseUrl, '/') . '/user_management/sessions/logout?' . http_build_query($query);
    }

    // -- H13: JWKS helper --

    /**
     * Build the JWKS URL for the given client ID.
     *
     * @param string $clientId The WorkOS client ID.
     * @param string $baseUrl The WorkOS API base URL.
     * @return string The JWKS URL.
     */
    public static function getJwksUrl(
        string $clientId,
        string $baseUrl = 'https://api.workos.com/',
    ): string {
        return rtrim($baseUrl, '/') . "/sso/jwks/{$clientId}";
    }

    /**
     * Fetch the JWKS keys for the given client ID.
     *
     * @param string $clientId The WorkOS client ID.
     * @param string|null $baseUrl Optional API base URL to fetch the JWKS from. When null, the
     *   client's configured base URL is used.
     * @return array The JWKS response.
     */
    public function fetchJwks(string $clientId, ?string $baseUrl = null): array
    {
        $response = $this->client->request(
            method: 'GET',
            path: "sso/jwks/{$clientId}",
            options: $baseUrl !== null ? new RequestOptions(baseUrl: $baseUrl) : null,
        );
        if ($response === null) {
            throw new \RuntimeException('Failed to fetch JWKS: empty response');
        }
        return $response;
    }

    /**
     * Return the JWKS for `$clientId`, served from an in-memory cache
     * with a {@see JWKS_CACHE_TTL_SECONDS}-second TTL. Set
     * `$forceRefresh` to bypass the cache after a `kid` miss, which
     * lets newly-rotated keys be discovered without waiting for TTL
     * expiry.
     *
     * @return array<string, mixed>
     */
    private function getCachedJwks(string $clientId, ?string $baseUrl = null, bool $forceRefresh = false): array
    {
        $now = time();
        $cacheKey = ($baseUrl ?? '') . '|' . $clientId;
        $entry = $this->jwksCache[$cacheKey] ?? null;
        if (
            !$forceRefresh
            && $entry !== null
            && ($now - $entry['fetched_at']) < self::JWKS_CACHE_TTL_SECONDS
        ) {
            return $entry['keys'];
        }

        $keys = $this->fetchJwks($clientId, $baseUrl);
        $this->jwksCache[$cacheKey] = ['keys' => $keys, 'fetched_at' => $now];

        return $keys;
    }

    /**
     * Tell if a `kid` miss can start a JWKS refetch for `$clientId` at this
     * time. A `true` result starts the cooldown, so the caller must do the
     * refetch. A refetch that fails also uses the cooldown.
     */
    private function startKidMissRefetch(string $clientId): bool
    {
        $now = time();
        $last = $this->jwksKidMissRefetchedAt[$clientId] ?? null;
        if ($last !== null) {
            $elapsed = $now - $last;
            // A negative value shows that the clock moved back. In that
            // condition, the cooldown does not apply.
            if ($elapsed >= 0 && $elapsed < self::JWKS_KID_MISS_COOLDOWN_SECONDS) {
                return false;
            }
        }
        $this->jwksKidMissRefetchedAt[$clientId] = $now;

        return true;
    }

    /**
     * Private members of a JSON Web Key (RFC 7518 sections 6.2.2 and 6.3.2,
     * RFC 8037 section 2, and `priv` of an AKP key). The JWT library never
     * gets these members.
     */
    private const PRIVATE_JWK_MEMBERS = [
        'd' => true,
        'p' => true,
        'q' => true,
        'dp' => true,
        'dq' => true,
        'qi' => true,
        'oth' => true,
        'priv' => true,
    ];

    /**
     * Tell if the JWT library can verify `$alg` with a public key.
     *
     * This verifier has no list of permitted algorithm names. The table of
     * the JWT library (firebase/php-jwt) is the support. An algorithm that
     * the table does not have cannot verify. Thus an unsigned token is not
     * valid.
     *
     * Guard for a library gap: a key of the library has no type. As a
     * result, the library can use the text of a public key as a MAC secret.
     * A JWKS has no secret. Thus an algorithm of the MAC family of the
     * library never verifies.
     */
    private static function isPublicKeyAlgorithm(string $alg): bool
    {
        $family = JWT::$supported_algs[$alg][0] ?? null;

        return $family !== null && $family !== 'hash_hmac';
    }

    /**
     * Decode and validate an access token JWT.
     *
     * The JWT library (firebase/php-jwt) verifies the JWS signature with a
     * key of the JWKS published for `$clientId`. This verifier has no list
     * of permitted algorithm names. WorkOS selects the algorithm when it
     * publishes a key.
     * The `alg` member of the key must be equal to the `alg` of the token,
     * and the library must have that algorithm. A JWKS key needs an `alg`
     * member, because the library takes the algorithm of a key from that
     * member. A token for a key with no `alg` member is not valid. The
     * method also rejects a `crit` header. It requires a numeric exp claim
     * that is not expired. If `$issuer` is not null, the `iss` claim must be
     * equal to one of the accepted issuers. This is the only path used by
     * {@see authenticate()}; callers must not bypass it.
     *
     * @param string $accessToken The JWT access token.
     * @param string $clientId The WorkOS client ID (used to fetch JWKS).
     * @param string|array<string>|null $issuer Accepted `iss` value(s), or null to skip the check.
     * @param string|null $baseUrl API base URL to fetch the JWKS from, or null for the client's own.
     * @return array The decoded JWT claims.
     * @throws \InvalidArgumentException If the token cannot be decoded or fails verification.
     */
    private function decodeAccessToken(
        string $accessToken,
        string $clientId,
        string|array|null $issuer = null,
        ?string $baseUrl = null,
    ): array {
        $parts = explode('.', $accessToken);
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Invalid JWT format');
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $headerJson = self::base64UrlDecode($headerB64);
        if ($headerJson === false) {
            throw new \InvalidArgumentException('Invalid JWT header encoding');
        }
        $header = json_decode($headerJson, true);
        if (!is_array($header)) {
            throw new \InvalidArgumentException('Invalid JWT header JSON');
        }

        // This check stops an unsigned token, a MAC token, and each
        // algorithm that the JWT library does not have, before the SDK
        // requests the JWKS.
        $alg = $header['alg'] ?? null;
        if (!is_string($alg) || !self::isPublicKeyAlgorithm($alg)) {
            throw new \InvalidArgumentException('Unsupported JWT algorithm');
        }

        // A `crit` header names extensions that the recipient must understand
        // (RFC 7515 section 4.1.11). This SDK understands no extension, so a
        // token with a `crit` header is not valid.
        if (array_key_exists('crit', $header)) {
            throw new \InvalidArgumentException('Unsupported JWT crit header');
        }

        $payloadJson = self::base64UrlDecode($payloadB64);
        if ($payloadJson === false) {
            throw new \InvalidArgumentException('Invalid JWT payload encoding');
        }
        $decoded = json_decode($payloadJson, true);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException('Invalid JWT payload JSON');
        }

        $signature = self::base64UrlDecode($signatureB64);
        if ($signature === false || $signature === '') {
            throw new \InvalidArgumentException('Invalid JWT signature encoding');
        }

        // Resolve a JWK matching the header `kid`. Without a `kid` we won't
        // guess — refuse rather than try every key, which would mask key
        // rotation bugs.
        $kid = $header['kid'] ?? null;
        if (!is_string($kid) || $kid === '') {
            throw new \InvalidArgumentException('JWT header missing kid');
        }

        // Try the cached JWKS first; if it has no key for the `kid` and the
        // algorithm, force a refresh once to handle key rotation, then fail
        // if still unknown. A cooldown limits the rate of this forced refresh.
        // An entry that the JWT library cannot import is not a key. An entry
        // that isKeyOfItsAlgorithm() rejects is also not a key. An EC key
        // or an RSA key that OpenSSL cannot use is such an entry.
        $jwks = $this->getCachedJwks($clientId, $baseUrl);
        $candidates = self::findVerificationJwks($jwks, $kid, $alg);
        $verified = self::verifySignature($accessToken, $signature, $candidates);
        if ($verified === null && $this->startKidMissRefetch($clientId)) {
            $jwks = $this->getCachedJwks($clientId, $baseUrl, forceRefresh: true);
            $candidates = self::findVerificationJwks($jwks, $kid, $alg);
            $verified = self::verifySignature($accessToken, $signature, $candidates);
        }
        if ($verified === null) {
            throw new \InvalidArgumentException('No JWKS key matches JWT kid and algorithm');
        }

        if (!$verified) {
            throw new \InvalidArgumentException('JWT signature verification failed');
        }

        // Require expiration after signature verification; missing or malformed
        // claims must not bypass the expiry check.
        if (!isset($decoded['exp']) || !is_numeric($decoded['exp'])) {
            throw new \InvalidArgumentException('JWT exp claim is missing or invalid');
        }
        // Compare as float so fractional NumericDate values are not truncated
        // before the boundary check.
        if ((float) $decoded['exp'] <= time()) {
            throw new \InvalidArgumentException('JWT has expired');
        }

        if ($issuer !== null) {
            $accepted = is_array($issuer) ? $issuer : [$issuer];
            $iss = $decoded['iss'] ?? null;
            if (!is_string($iss) || !in_array($iss, $accepted, true)) {
                throw new \InvalidArgumentException('JWT issuer mismatch');
            }
        }

        // TODO(security-fix-plan.md, finding #60): enforce `iss` and `aud` by
        // default once the canonical WorkOS values are empirically confirmed.
        // The other WorkOS SDKs (Ruby, Python) currently skip `aud` verification
        // and only check `iss` when configured, so the canonical values are not
        // authoritatively documented in this repo. Track resolution under
        // "Open questions / follow-ups" in the plan.

        return $decoded;
    }

    /**
     * Whether verified claims belong to a user session access token. Other
     * token types signed by the same environment key (agent and widget
     * tokens) must not authenticate a session cookie.
     *
     * @param array<string, mixed> $claims
     */
    private static function isUserAccessToken(array $claims): bool
    {
        $subProfile = $claims['sub_profile'] ?? null;

        return is_string($claims['sid'] ?? null)
            && (is_int($claims['auth_time'] ?? null) || is_float($claims['auth_time'] ?? null))
            && ($subProfile === null || $subProfile === 'user')
            && !isset($claims['sub_type']);
    }

    /**
     * Decode a base64url-encoded segment, tolerating missing padding.
     *
     * @return string|false The decoded bytes, or false on malformed input.
     */
    private static function base64UrlDecode(string $segment): string|false
    {
        $remainder = strlen($segment) % 4;
        if ($remainder !== 0) {
            $segment .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($segment, '-_', '+/'), true);
    }

    /**
     * Find the entries of the raw JWKS response that can be the key of a
     * token with the given `kid` and `alg`.
     *
     * An entry is a candidate only if:
     * - its `kid` is equal to the token `kid`;
     * - its `alg` member is equal to `$alg`;
     * - its `use` member is absent or `sig`.
     *
     * Each comparison is exact. A member with a null value is an absent
     * member. An entry with no `alg` member is not a candidate, because the
     * JWT library takes the algorithm of a key from that member. A symmetric
     * key (`oct`) is never a candidate. An entry that is not a candidate is
     * never an error.
     *
     * @param array<string, mixed> $jwks
     * @return list<array<string, mixed>>
     */
    private static function findVerificationJwks(array $jwks, string $kid, string $alg): array
    {
        $keys = $jwks['keys'] ?? null;
        if (!is_array($keys)) {
            return [];
        }
        $candidates = [];
        foreach ($keys as $jwk) {
            if (!is_array($jwk) || ($jwk['kid'] ?? null) !== $kid) {
                continue;
            }
            if (($jwk['kty'] ?? null) === 'oct') {
                continue;
            }
            if (($jwk['alg'] ?? null) !== $alg) {
                continue;
            }
            if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
                continue;
            }
            $candidates[] = $jwk;
        }

        return $candidates;
    }

    /**
     * Verify the JWS signature of `$jwt` with the candidate JWKS entries.
     *
     * The JWT library (firebase/php-jwt) imports one entry, compares the
     * algorithm of the key with the header algorithm, and verifies the
     * signature. The SDK does not give an algorithm name to the library.
     * Usually there is one candidate. If the library cannot verify the token
     * with an entry, the SDK uses the subsequent candidate. Thus an entry
     * that the library cannot import does not stop a good key that has the
     * same `kid`. Each error of the library is a failed verification.
     *
     * A candidate is a key only if the library imports it and
     * {@see isKeyOfItsAlgorithm()} accepts it.
     *
     * @param string $signature The decoded signature of `$jwt`.
     * @param list<array<string, mixed>> $candidates
     * @return bool|null True if a candidate verifies the signature. False if
     *   a candidate is a key and no candidate verifies the signature. Null
     *   if no candidate is a key.
     */
    private static function verifySignature(string $jwt, string $signature, array $candidates): ?bool
    {
        // The library has its own checks of the exp, nbf and iat claims.
        // Their clock and leeway are static properties that the application
        // can also set. For the time of the library calls, the values below
        // stop the comparison of these claims with the clock. Then the SDK
        // puts the values of the application back. The library still has
        // two checks that this SDK does not have. The library rejects an
        // iat or nbf claim that is not a number. It also rejects an nbf
        // claim that is larger than the largest integer of PHP. It does
        // the same for an iat claim when the token has no nbf claim. The
        // library compares these values as floating-point numbers. The
        // claims checks of this SDK come after this method.
        $leeway = JWT::$leeway;
        $timestamp = JWT::$timestamp;

        // Guard for a library gap: for some malformed keys and signatures
        // the library raises a PHP warning or a deprecation notice. This
        // handler keeps them away from the application.
        set_error_handler(static fn (): bool => true);
        try {
            JWT::$leeway = PHP_INT_MAX;
            JWT::$timestamp = 0;
            $imported = false;
            foreach ($candidates as $jwk) {
                try {
                    $key = JWK::parseKey(array_diff_key($jwk, self::PRIVATE_JWK_MEMBERS));
                    if ($key === null || !self::isKeyOfItsAlgorithm($key)) {
                        continue;
                    }
                    $imported = true;
                    if (($jwk['kty'] ?? null) === 'EC' && !self::isEcdsaSignatureOfKey($signature, $key)) {
                        continue;
                    }
                    JWT::decode($jwt, $key);

                    return true;
                } catch (\Throwable) {
                    // The library cannot use this entry, or the signature
                    // is not valid.
                }
            }

            return $imported ? false : null;
        } finally {
            JWT::$leeway = $leeway;
            JWT::$timestamp = $timestamp;
            restore_error_handler();
        }
    }

    /**
     * Tell if the key that the library made from a JWKS entry can be a key
     * of the algorithm of that entry.
     *
     * A key of the library has no type, and the library does not load each
     * key. Thus the library can use a key with an algorithm that is not for
     * that key. It can also give a malformed key to the code that verifies.
     * This method has guards for five such gaps. The guards use the
     * function family and the hash in the table of the library, and the
     * key data that OpenSSL gives. Thus they need no algorithm name.
     *
     * 1. The library keeps the `x` member of an OKP entry as text. For an
     *    algorithm of its libsodium family, the library divides that text
     *    at each line break. It uses the last line that is not empty as
     *    the key. For a text with many line breaks, this step uses much
     *    memory. A base64url value has no line break. Thus a text key with
     *    a line break is not a key of an algorithm that is not of the
     *    OpenSSL family.
     * 2. An OKP entry can declare an algorithm of the OpenSSL family. The
     *    library then gives the text to OpenSSL or to the phpseclib
     *    package as a key. The OpenSSL functions of PHP read a text that
     *    starts with `file://` as the path of a key file. The phpseclib
     *    package reads many forms of text. Thus a text key of the OpenSSL
     *    family must be a PEM text. The library makes a PEM text for an EC
     *    entry.
     * 3. The library does not load the PEM text of an EC entry. For
     *    example, OpenSSL cannot load that text if the point is not on the
     *    curve that the entry declares. A key that OpenSSL cannot load is
     *    not a key.
     * 4. The library has only a minimum key size for an ECDSA algorithm.
     *    Thus a key on a larger curve verifies a token of an algorithm
     *    with a smaller hash. The hash of the algorithm must have the size
     *    of the curve. The SDK compares the sizes in steps of 64 bits,
     *    because a curve of 521 bits uses a hash of 512 bits. This check
     *    cannot find a difference between two curves of the same size.
     * 5. For its RSASSA-PSS algorithm, the library gives an RSA key to the
     *    phpseclib package. OpenSSL has limits for the size of the modulus
     *    and of the public exponent of an RSA key. The package can do the
     *    calculation with its own code, which has no such limits. A large
     *    exponent then stops the application for many seconds. Thus an RSA
     *    key is a key only if OpenSSL can do a public key operation with
     *    it. The SDK asks OpenSSL for the public key operation of a
     *    signature check. The input is a block of zero bytes that has the
     *    size of the modulus. The SDK does not ask for RSA encryption with
     *    no padding. In FIPS mode, the OpenSSL of some Linux distributions
     *    refuses that encryption for each key.
     */
    private static function isKeyOfItsAlgorithm(Key $key): bool
    {
        [$family, $hash] = JWT::$supported_algs[$key->getAlgorithm()];
        $material = $key->getKeyMaterial();
        if ($family !== 'openssl') {
            return !is_string($material) || !str_contains($material, "\n");
        }
        if (is_string($material) && !str_starts_with($material, '-----BEGIN ')) {
            return false;
        }
        $publicKey = openssl_pkey_get_public($material);
        $details = $publicKey === false ? false : openssl_pkey_get_details($publicKey);
        if ($details === false) {
            return false;
        }
        if (isset($details['ec'])) {
            return intdiv($details['bits'], 64) === intdiv(8 * strlen(hash($hash, '', true)), 64);
        }
        if (isset($details['rsa'])) {
            $block = str_repeat("\x00", strlen($details['rsa']['n']));

            return openssl_public_decrypt($block, $result, $publicKey, OPENSSL_NO_PADDING);
        }

        return true;
    }

    /**
     * Tell if `$signature` has the size of an ECDSA signature of the EC key
     * `$key`.
     *
     * Guard for a library gap: the library divides an ECDSA signature into
     * two parts and removes the zero bytes at the start of each part. Thus
     * it also accepts a signature that is too long or too short. The JWS
     * form is r || s, and each part has the size of the curve (RFC 7518
     * section 3.4).
     */
    private static function isEcdsaSignatureOfKey(string $signature, Key $key): bool
    {
        $bits = self::curveBits($key);

        return $bits !== null && strlen($signature) === 2 * intdiv($bits + 7, 8);
    }

    /**
     * Give the size in bits of the curve of the EC key `$key`. The result is
     * null if OpenSSL cannot load the key.
     */
    private static function curveBits(Key $key): ?int
    {
        $publicKey = openssl_pkey_get_public($key->getKeyMaterial());
        $details = $publicKey === false ? false : openssl_pkey_get_details($publicKey);

        return $details === false ? null : $details['bits'];
    }
}
