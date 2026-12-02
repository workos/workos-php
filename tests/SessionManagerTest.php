<?php

declare(strict_types=1);
// @oagen-ignore-file
// Hand-maintained tests for the SessionManager module (H04-H07, H13).

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WorkOS\SessionManager;
use WorkOS\TestHelper;

class SessionManagerTest extends TestCase
{
    use TestHelper;

    private string $cookiePassword;

    protected function setUp(): void
    {
        parent::setUp();
        // Generate a valid 32-byte key for sodium_crypto_secretbox
        $this->cookiePassword = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    // -- H06: seal/unseal --

    public function testSealAndUnsealData(): void
    {
        $data = ['access_token' => 'tok_123', 'refresh_token' => 'ref_456'];
        $sealed = SessionManager::sealData($data, $this->cookiePassword);
        $this->assertIsString($sealed);
        $this->assertNotSame(json_encode($data), $sealed);

        $unsealed = SessionManager::unsealData($sealed, $this->cookiePassword);
        $this->assertSame($data, $unsealed);
    }

    public function testUnsealWithWrongKey(): void
    {
        $data = ['access_token' => 'tok_123'];
        $sealed = SessionManager::sealData($data, $this->cookiePassword);

        $wrongKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $this->expectException(\InvalidArgumentException::class);
        SessionManager::unsealData($sealed, $wrongKey);
    }

    // -- H07: Auth response sealing --

    public function testSealSessionFromAuthResponse(): void
    {
        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: 'access_tok_123',
            refreshToken: 'refresh_tok_456',
            cookiePassword: $this->cookiePassword,
            user: ['id' => 'usr_123', 'email' => 'test@example.com'],
        );

        $this->assertIsString($sealed);

        $unsealed = SessionManager::unsealData($sealed, $this->cookiePassword);
        $this->assertSame('access_tok_123', $unsealed['access_token']);
        $this->assertSame('refresh_tok_456', $unsealed['refresh_token']);
        $this->assertSame('usr_123', $unsealed['user']['id']);
    }

    // -- H04: Session cookie authenticate --

    public function testAuthenticateNoSession(): void
    {
        $client = $this->createMockClient([]);
        $result = $client->sessionManager()->authenticate(
            sessionData: '',
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );
        $this->assertFalse($result['authenticated']);
        $this->assertSame('no_session_cookie_provided', $result['reason']);
    }

    public function testAuthenticateInvalidCookie(): void
    {
        $client = $this->createMockClient([]);
        $result = $client->sessionManager()->authenticate(
            sessionData: 'not-a-valid-sealed-string',
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_session_cookie', $result['reason']);
    }

    public function testAuthenticateMissingAccessToken(): void
    {
        $sealed = SessionManager::sealData(
            ['refresh_token' => 'ref_123'],
            $this->cookiePassword,
        );

        $client = $this->createMockClient([]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_session_cookie', $result['reason']);
    }

    // -- H13: JWKS helper --

    public function testGetJwksUrl(): void
    {
        $url = SessionManager::getJwksUrl('client_123');
        $this->assertSame('https://api.workos.com/sso/jwks/client_123', $url);
    }

    public function testGetJwksUrlCustomBase(): void
    {
        $url = SessionManager::getJwksUrl('client_123', 'https://custom.workos.com/');
        $this->assertSame('https://custom.workos.com/sso/jwks/client_123', $url);
    }

    public function testFetchJwks(): void
    {
        $fixture = ['keys' => [['kty' => 'RSA', 'kid' => 'key_1']]];
        $client = $this->createMockClient([['status' => 200, 'body' => $fixture]]);
        $result = $client->sessionManager()->fetchJwks('client_123');
        $this->assertArrayHasKey('keys', $result);
        $request = $this->getLastRequest();
        $this->assertStringEndsWith('sso/jwks/client_123', $request->getUri()->getPath());
    }

    public function testSessionManagerAccessibleFromClient(): void
    {
        $client = $this->createMockClient([]);
        $this->assertInstanceOf(SessionManager::class, $client->sessionManager());
    }

    // -- security-fix-plan.md finding #60: JWS verification --

    /**
     * Build a JWKS dict + signed JWT for verification tests.
     *
     * @param array<string, mixed> $claims
     * @param string $alg The `alg` value to advertise in the JWT header.
     * @return array{0: array<string, mixed>, 1: string} JWKS, signed JWT.
     */
    private function buildSignedJwt(array $claims, string $alg = 'RS256', string $kid = 'kid_test'): array
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $details = openssl_pkey_get_details($key);

        $b64u = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        $header = $b64u(json_encode(['alg' => $alg, 'typ' => 'JWT', 'kid' => $kid]));
        $payload = $b64u(json_encode($claims + ['auth_time' => time()]));
        $signingInput = $header . '.' . $payload;

        openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256);
        $jwt = $signingInput . '.' . $b64u($signature);

        $jwk = [
            'kty' => 'RSA',
            'kid' => $kid,
            'alg' => 'RS256',
            'use' => 'sig',
            'n' => $b64u($details['rsa']['n']),
            'e' => $b64u($details['rsa']['e']),
        ];

        return [['keys' => [$jwk]], $jwt];
    }

    public function testAuthenticateValidatesSignedJwt(): void
    {
        [$jwks, $jwt] = $this->buildSignedJwt([
            'sid' => 'session_test',
            'org_id' => 'org_test',
            'exp' => time() + 3600,
        ]);

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
            user: ['id' => 'usr_test'],
        );

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_test', $result['session_id']);
        $this->assertSame('org_test', $result['organization_id']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function nonUserAccessTokenClaimsProvider(): array
    {
        return [
            'agent sub_profile' => [['sub_profile' => 'ai_agent']],
            'widget sub_type' => [['sub_type' => 'authkit']],
            'missing auth_time' => [['auth_time' => null]],
            'string auth_time' => [['auth_time' => '1700000000']],
            'missing sid' => [['sid' => null]],
            'numeric sid' => [['sid' => 123]],
        ];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('nonUserAccessTokenClaimsProvider')]
    public function testAuthenticateRejectsNonUserAccessToken(array $claims): void
    {
        [$jwks, $jwt] = $this->buildSignedJwt($claims + ['sid' => 'session_test', 'exp' => time() + 3600]);
        $sealed = SessionManager::sealData(['access_token' => $jwt], $this->cookiePassword);

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateAcceptsUserSubProfile(): void
    {
        [$jwks, $jwt] = $this->buildSignedJwt([
            'sid' => 'session_test',
            'sub_profile' => 'user',
            'exp' => time() + 3600,
        ]);
        $sealed = SessionManager::sealData(['access_token' => $jwt], $this->cookiePassword);

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function expirationClaimsProvider(): array
    {
        // The isolated test clock is fixed at 1700000000.
        return [
            'missing' => [[], false],
            'null' => [['exp' => null], false],
            'non-numeric string' => [['exp' => 'never'], false],
            'empty string' => [['exp' => ''], false],
            'true' => [['exp' => true], false],
            'false' => [['exp' => false], false],
            'array' => [['exp' => [1700003600]], false],
            'object' => [['exp' => (object) ['value' => 1700003600]], false],
            'expired' => [['exp' => 1699999999], false],
            'expired numeric string' => [['exp' => '1699999999'], false],
            'exactly now' => [['exp' => 1700000000], false],
            'exactly now numeric string' => [['exp' => '1700000000'], false],
            'future' => [['exp' => 1700000001], true],
            'future numeric string' => [['exp' => '1700000001'], true],
            'future float' => [['exp' => 1700000001.5], true],
            'expired float' => [['exp' => 1699999999.5], false],
            'fractional second after now' => [['exp' => 1700000000.5], true],
        ];
    }

    #[DataProvider('expirationClaimsProvider')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthenticateRequiresUnexpiredNumericExp(array $claims, bool $authenticated): void
    {
        // Keep the exact expiry boundary deterministic without changing the
        // production clock or leaking the clock override into other tests.
        require __DIR__ . '/Fixtures/session_expiration_clock.php';

        [$jwks, $jwt] = $this->buildSignedJwt(['sid' => 'session_test'] + $claims);
        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertSame($authenticated, $result['authenticated']);
        if ($authenticated) {
            $this->assertSame('session_test', $result['session_id']);
        } else {
            $this->assertSame('invalid_jwt', $result['reason']);
        }
    }

    /**
     * @param string|array<string>|null $issuer
     * @return array<string, mixed>
     */
    private function authenticateWithIssuer(string|array|null $issuer, ?string $iss): array
    {
        $claims = ['sid' => 'session_iss', 'exp' => time() + 3600];
        if ($iss !== null) {
            $claims['iss'] = $iss;
        }
        [$jwks, $jwt] = $this->buildSignedJwt($claims);

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);

        return $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
            issuer: $issuer,
        );
    }

    public function testAuthenticateIgnoresIssuerWhenNotConfigured(): void
    {
        $result = $this->authenticateWithIssuer(null, 'https://other.example.com');
        $this->assertTrue($result['authenticated']);
    }

    public function testAuthenticateAcceptsMatchingIssuer(): void
    {
        $result = $this->authenticateWithIssuer('https://api.workos.com', 'https://api.workos.com');
        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_iss', $result['session_id']);
    }

    public function testAuthenticateRejectsMismatchedIssuer(): void
    {
        $result = $this->authenticateWithIssuer('https://api.workos.com', 'https://other.example.com');
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateRejectsMissingIssWhenIssuerConfigured(): void
    {
        $result = $this->authenticateWithIssuer('https://api.workos.com', null);
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateAcceptsAnyListedIssuer(): void
    {
        $result = $this->authenticateWithIssuer(
            ['https://api.workos.com', 'https://auth.example.com'],
            'https://auth.example.com',
        );
        $this->assertTrue($result['authenticated']);
    }

    public function testAuthenticateRejectsAllTokensWhenIssuerListIsEmpty(): void
    {
        $result = $this->authenticateWithIssuer([], 'https://api.workos.com');
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateRejectsTamperedSignature(): void
    {
        [$jwks, $jwt] = $this->buildSignedJwt([
            'sid' => 'session_test',
            'exp' => time() + 3600,
        ]);

        // Flip a byte in the middle of the signature segment so the base64
        // decoder produces a clearly different signature. Avoids the trailing
        // padding bits that base64url can canonicalise away.
        $parts = explode('.', $jwt);
        $sig = $parts[2];
        $mid = intdiv(strlen($sig), 2);
        $parts[2] = substr($sig, 0, $mid) . ($sig[$mid] === 'A' ? 'B' : 'A') . substr($sig, $mid + 1);
        $tampered = implode('.', $parts);

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $tampered,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateRejectsAlgNone(): void
    {
        // Forge a `none`-algorithm token; signature verification must refuse
        // even before fetching JWKS.
        $b64u = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $header = $b64u(json_encode(['alg' => 'none', 'typ' => 'JWT', 'kid' => 'kid_test']));
        $payload = $b64u(json_encode(['sid' => 'session_test', 'exp' => time() + 3600]));
        $jwt = $header . '.' . $payload . '.';

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        $client = $this->createMockClient([]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateRejectsUnknownKid(): void
    {
        [, $jwt] = $this->buildSignedJwt(
            ['sid' => 'session_test', 'exp' => time() + 3600],
            'RS256',
            'kid_signed_with',
        );

        // JWKS advertises a different kid than the token claims.
        $otherJwks = ['keys' => [['kty' => 'RSA', 'kid' => 'kid_other', 'n' => 'AQ', 'e' => 'AQAB']]];

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        // Queue TWO identical responses: the first satisfies the cached lookup,
        // the second satisfies the forced refresh triggered by the kid miss.
        // This exercises the "No JWKS key matches JWT kid" guard in
        // decodeAccessToken rather than falsely passing on a MockHandler queue
        // exhaustion (OutOfBoundsException caught by authenticate()).
        $client = $this->createMockClient([
            ['status' => 200, 'body' => $otherJwks],
            ['status' => 200, 'body' => $otherJwks],
        ]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateCachesJwksAcrossCalls(): void
    {
        [$jwks, $jwt] = $this->buildSignedJwt([
            'sid' => 'session_test',
            'exp' => time() + 3600,
        ]);

        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        // Only ONE JWKS response is queued; a second fetch would make
        // the MockHandler throw, so successful back-to-back authenticate
        // calls prove the cache served the second one.
        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $sessionManager = $client->sessionManager();

        $first = $sessionManager->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );
        $second = $sessionManager->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertTrue($first['authenticated']);
        $this->assertTrue($second['authenticated']);
        $this->assertCount(1, $this->requestHistory);
    }

    public function testAuthenticateRefreshesJwksOnUnknownKid(): void
    {
        // Seed the cache with a JWKS that only knows `kid_old`, then
        // present a token signed with `kid_new`. The kid-miss path
        // should force a refresh and find `kid_new` in the second
        // JWKS response.
        [$oldJwks] = $this->buildSignedJwt(
            ['sid' => 'session_old', 'exp' => time() + 3600],
            'RS256',
            'kid_old',
        );

        [$newJwks, $newJwt] = $this->buildSignedJwt(
            ['sid' => 'session_new', 'exp' => time() + 3600],
            'RS256',
            'kid_new',
        );

        $sealedNew = SessionManager::sealSessionFromAuthResponse(
            accessToken: $newJwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );

        $client = $this->createMockClient([
            ['status' => 200, 'body' => $oldJwks],
            ['status' => 200, 'body' => $newJwks],
        ]);
        $sessionManager = $client->sessionManager();

        $result = $sessionManager->authenticate(
            sessionData: $sealedNew,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_new', $result['session_id']);
        $this->assertCount(2, $this->requestHistory);
    }

    // -- RS256 and ES256 access tokens, JWKS with keys of more than one type --

    /**
     * Throwaway signing keys for the tests below. Each process generates
     * them one time.
     *
     * @var array<string, \OpenSSLAsymmetricKey>
     */
    private static array $signingKeys = [];

    private static ?string $ed25519KeyPair = null;

    private static function b64u(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * @param string $name `rsa`, `ec` (P-256) or `p384`.
     */
    private static function signingKey(string $name): \OpenSSLAsymmetricKey
    {
        return self::$signingKeys[$name] ??= openssl_pkey_new(match ($name) {
            'rsa' => ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048],
            'ec' => ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'],
            'p384' => ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'],
        });
    }

    private static function ed25519KeyPair(): string
    {
        return self::$ed25519KeyPair ??= sodium_crypto_sign_keypair();
    }

    /**
     * The public JWK of a signing key. Its `kid` is `kid_<name>`.
     *
     * @param string $name `rsa`, `ec` (P-256) or `p384`.
     * @param array<string, mixed> $members Members to add or to replace.
     * @param array<string> $without Members to remove.
     * @return array<string, mixed>
     */
    private static function jwk(string $name, array $members = [], array $without = []): array
    {
        $details = openssl_pkey_get_details(self::signingKey($name));

        if ($name === 'rsa') {
            $jwk = [
                'kty' => 'RSA',
                'kid' => 'kid_rsa',
                'alg' => 'RS256',
                'use' => 'sig',
                'n' => self::b64u($details['rsa']['n']),
                'e' => self::b64u($details['rsa']['e']),
            ];
        } else {
            // OpenSSL removes leading zero bytes. A JWK coordinate has the
            // full width of the curve.
            $size = $name === 'ec' ? 32 : 48;
            $jwk = [
                'kty' => 'EC',
                'kid' => 'kid_' . $name,
                'alg' => $name === 'ec' ? 'ES256' : 'ES384',
                'use' => 'sig',
                'crv' => $name === 'ec' ? 'P-256' : 'P-384',
                'x' => self::b64u(str_pad($details['ec']['x'], $size, "\x00", STR_PAD_LEFT)),
                'y' => self::b64u(str_pad($details['ec']['y'], $size, "\x00", STR_PAD_LEFT)),
            ];
        }

        return array_diff_key($members + $jwk, array_flip($without));
    }

    /**
     * An OKP (Ed25519) public JWK for the key pair of {@see ed25519KeyPair()}.
     *
     * @return array<string, mixed>
     */
    private static function okpJwk(): array
    {
        return [
            'kty' => 'OKP',
            'kid' => 'kid_okp',
            'alg' => 'EdDSA',
            'use' => 'sig',
            'crv' => 'Ed25519',
            'x' => self::b64u(sodium_crypto_sign_publickey(self::ed25519KeyPair())),
        ];
    }

    /**
     * The `header.payload` part of a user session access token.
     *
     * @param array<string, mixed> $header Header members to add.
     */
    private static function signingInput(string $alg, string $kid, array $header = []): string
    {
        $claims = ['sid' => 'session_test', 'auth_time' => time(), 'exp' => time() + 3600];

        return self::b64u(json_encode(['alg' => $alg, 'typ' => 'JWT', 'kid' => $kid] + $header))
            . '.' . self::b64u(json_encode($claims));
    }

    /**
     * An RSASSA-PKCS1-v1_5 signature by the `rsa` key.
     */
    private static function rsaSignature(string $data, int $hash = OPENSSL_ALGO_SHA256): string
    {
        openssl_sign($data, $signature, self::signingKey('rsa'), $hash);

        return $signature;
    }

    /**
     * An ECDSA signature by an EC key: the JWS form `r || s`, or the DER
     * form that OpenSSL writes when `$der` is true.
     *
     * @param string $name `ec` (P-256) or `p384`.
     */
    private static function ecdsaSignature(
        string $data,
        string $name = 'ec',
        bool $der = false,
        int $hash = OPENSSL_ALGO_SHA256,
    ): string {
        openssl_sign($data, $signature, self::signingKey($name), $hash);
        if ($der) {
            return $signature;
        }

        // DER: SEQUENCE { INTEGER r, INTEGER s }. All lengths are one byte
        // for these curves.
        $size = $name === 'ec' ? 32 : 48;
        $raw = '';
        $offset = 2;
        for ($i = 0; $i < 2; $i++) {
            $length = ord($signature[$offset + 1]);
            $integer = ltrim(substr($signature, $offset + 2, $length), "\x00");
            $raw .= str_pad($integer, $size, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    /**
     * A correctly signed token: RS256 by the `rsa` key, or ES256 by the
     * `ec` key. The default `kid` is the `kid` of that key.
     *
     * @param array<string, mixed> $header Header members to add.
     */
    private static function signedJwt(string $alg, ?string $kid = null, array $header = []): string
    {
        $input = self::signingInput($alg, $kid ?? ($alg === 'RS256' ? 'kid_rsa' : 'kid_ec'), $header);
        $signature = $alg === 'RS256' ? self::rsaSignature($input) : self::ecdsaSignature($input);

        return $input . '.' . self::b64u($signature);
    }

    /**
     * Authenticate a sealed session that holds `$jwt`. The mock client has
     * `$jwksResponses` responses, and each response is `$jwks`. The session
     * check must not raise a PHP warning or notice.
     *
     * @param array<string, mixed> $jwks
     * @return array<string, mixed>
     */
    private function authenticateJwt(string $jwt, array $jwks, int $jwksResponses = 1): array
    {
        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );
        $client = $this->createMockClient(
            array_fill(0, $jwksResponses, ['status' => 200, 'body' => $jwks]),
        );

        // Some frameworks change a PHP warning into an exception. Record
        // each warning here, so that a test can fail on it.
        $phpErrors = [];
        set_error_handler(static function (int $level, string $message) use (&$phpErrors): bool {
            $phpErrors[] = $message;

            return true;
        });
        try {
            $result = $client->sessionManager()->authenticate(
                sessionData: $sealed,
                cookiePassword: $this->cookiePassword,
                clientId: 'client_123',
            );
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $phpErrors);

        return $result;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function assertInvalidJwt(array $result): void
    {
        $this->assertFalse($result['authenticated']);
        $this->assertSame('invalid_jwt', $result['reason']);
    }

    public function testAuthenticateAcceptsEs256Token(): void
    {
        $result = $this->authenticateJwt(self::signedJwt('ES256'), ['keys' => [self::jwk('ec')]]);

        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_test', $result['session_id']);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: array<string>}>
     */
    public static function mixedJwksProvider(): array
    {
        return [
            'RS256 token, RSA key then EC key' => ['RS256', ['rsa', 'ec']],
            'RS256 token, EC key then RSA key' => ['RS256', ['ec', 'rsa']],
            'ES256 token, RSA key then EC key' => ['ES256', ['rsa', 'ec']],
            'ES256 token, EC key then RSA key' => ['ES256', ['ec', 'rsa']],
        ];
    }

    /**
     * @param array<string> $keyOrder
     */
    #[DataProvider('mixedJwksProvider')]
    public function testAuthenticateAcceptsBothAlgorithmsWithMixedJwks(string $alg, array $keyOrder): void
    {
        $jwks = ['keys' => array_map(static fn (string $name): array => self::jwk($name), $keyOrder)];

        $result = $this->authenticateJwt(self::signedJwt($alg), $jwks);

        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_test', $result['session_id']);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function allowedAlgorithmProvider(): array
    {
        return [
            'RS256' => ['RS256'],
            'ES256' => ['ES256'],
        ];
    }

    #[DataProvider('allowedAlgorithmProvider')]
    public function testAuthenticateIgnoresJwksEntriesItCannotUse(string $alg): void
    {
        $jwks = ['keys' => [
            // An Ed25519 key.
            self::okpJwk(),
            // An ML-DSA-44 key. Its public key has 1312 bytes.
            [
                'kty' => 'AKP',
                'kid' => 'kid_akp',
                'alg' => 'ML-DSA-44',
                'use' => 'sig',
                'pub' => self::b64u(random_bytes(1312)),
            ],
            // A key type that the SDK does not know, with members of
            // unusual types.
            [
                'kty' => 'FUTURE',
                'kid' => 'kid_future',
                'alg' => 'FUTURE-1',
                'n' => 12,
                'x' => true,
                'params' => ['a' => 1],
                'list' => [1, 2],
            ],
            // A key on a curve that ES256 does not use.
            self::jwk('p384'),
            // Keys of the supported types that are malformed.
            ['kty' => 'RSA', 'kid' => 'kid_bad_rsa', 'n' => [], 'e' => null],
            ['kty' => 'EC', 'kid' => 'kid_bad_ec', 'crv' => 'P-256', 'x' => 5],
            // Entries without `kid` or without `kty`.
            ['kty' => 'RSA', 'n' => 'AQ', 'e' => 'AQAB'],
            ['kid' => 'kid_no_kty'],
            // Entries that are not objects.
            'not a key',
            null,
            42,
            [],
            self::jwk('rsa'),
            self::jwk('ec'),
        ]];

        $result = $this->authenticateJwt(self::signedJwt($alg), $jwks);

        $this->assertTrue($result['authenticated']);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string>}>
     */
    public static function jwkOptionalMembersProvider(): array
    {
        // The SDK does not read these members, so the values are not real.
        $x5 = ['x5c' => ['bm90IGEgY2VydGlmaWNhdGU='], 'x5t#S256' => 'bm90IGEgdGh1bWJwcmludA'];

        return [
            'RSA key with x5c and x5t#S256' => ['RS256', $x5, []],
            'RSA key without x5c and x5t#S256' => ['RS256', [], []],
            'RSA key without alg' => ['RS256', [], ['alg']],
            'RSA key without use' => ['RS256', [], ['use']],
            'RSA key with kty, kid, n and e only' => ['RS256', [], ['alg', 'use']],
            'RSA key with null alg and null use' => ['RS256', ['alg' => null, 'use' => null], []],
            'EC key with x5c and x5t#S256' => ['ES256', $x5, []],
            'EC key without x5c and x5t#S256' => ['ES256', [], []],
            'EC key without alg' => ['ES256', [], ['alg']],
            'EC key without use' => ['ES256', [], ['use']],
            'EC key with kty, kid, crv, x and y only' => ['ES256', [], ['alg', 'use']],
            'EC key with null alg and null use' => ['ES256', ['alg' => null, 'use' => null], []],
        ];
    }

    /**
     * @param array<string, mixed> $members
     * @param array<string> $without
     */
    #[DataProvider('jwkOptionalMembersProvider')]
    public function testAuthenticateAcceptsJwkWithoutOptionalMembers(string $alg, array $members, array $without): void
    {
        $jwk = self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members, $without);

        $result = $this->authenticateJwt(self::signedJwt($alg), ['keys' => [$jwk]]);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string, 1: array<string>}>
     */
    public static function sharedKidProvider(): array
    {
        return [
            'RS256 token, RSA key first' => ['RS256', ['rsa', 'ec']],
            'RS256 token, EC key first' => ['RS256', ['ec', 'rsa']],
            'ES256 token, RSA key first' => ['ES256', ['rsa', 'ec']],
            'ES256 token, EC key first' => ['ES256', ['ec', 'rsa']],
        ];
    }

    /**
     * @param array<string> $keyOrder
     */
    #[DataProvider('sharedKidProvider')]
    public function testAuthenticateSelectsKeyByKidAndKeyType(string $alg, array $keyOrder): void
    {
        // Keys of different types can have the same `kid`.
        $jwks = ['keys' => array_map(
            static fn (string $name): array => self::jwk($name, ['kid' => 'kid_shared']),
            $keyOrder,
        )];

        $result = $this->authenticateJwt(self::signedJwt($alg, 'kid_shared'), $jwks);

        $this->assertTrue($result['authenticated']);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function algorithmConfusionProvider(): array
    {
        return [
            'RS256 header names the EC key, RSA signature' => ['RS256', 'kid_ec', 'rsa'],
            'RS256 header names the EC key, DER ECDSA signature' => ['RS256', 'kid_ec', 'ecdsa_der'],
            'RS256 header names the EC key, raw ECDSA signature' => ['RS256', 'kid_ec', 'ecdsa_raw'],
            'ES256 header names the RSA key, raw ECDSA signature' => ['ES256', 'kid_rsa', 'ecdsa_raw'],
            'ES256 header names the RSA key, RSA signature' => ['ES256', 'kid_rsa', 'rsa'],
        ];
    }

    #[DataProvider('algorithmConfusionProvider')]
    public function testAuthenticateRejectsKeyOfOtherAlgorithm(string $alg, string $kid, string $signer): void
    {
        $input = self::signingInput($alg, $kid);
        $signature = match ($signer) {
            'rsa' => self::rsaSignature($input),
            'ecdsa_der' => self::ecdsaSignature($input, der: true),
            'ecdsa_raw' => self::ecdsaSignature($input),
        };

        // The keys have no `alg` member, so only the key type can stop the
        // token. Three responses are available: the SDK can refetch the
        // JWKS one time, and a result that comes from an empty mock queue
        // is not possible.
        $jwks = ['keys' => [self::jwk('rsa', without: ['alg']), self::jwk('ec', without: ['alg'])]];
        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks, 3);

        $this->assertInvalidJwt($result);
        $this->assertLessThanOrEqual(2, count($this->requestHistory));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function disallowedAlgorithmProvider(): array
    {
        return [
            'HS256 keyed with the RSA public key' => ['HS256', 'kid_rsa', 'hmac'],
            'HS256 keyed with the EC public key' => ['HS256', 'kid_ec', 'hmac'],
            'HS384 keyed with the RSA public key' => ['HS384', 'kid_rsa', 'hmac'],
            'HS512 keyed with the RSA public key' => ['HS512', 'kid_rsa', 'hmac'],
            'none without a signature' => ['none', 'kid_rsa', 'empty'],
            'None without a signature' => ['None', 'kid_rsa', 'empty'],
            'NONE without a signature' => ['NONE', 'kid_ec', 'empty'],
            'none with an RSA signature' => ['none', 'kid_rsa', 'rsa'],
            'RS384 with a good signature' => ['RS384', 'kid_rsa', 'rsa'],
            'PS256 header with an RSA signature' => ['PS256', 'kid_rsa', 'rsa'],
            'ES384 with a good signature by the P-384 key' => ['ES384', 'kid_p384', 'ecdsa_p384'],
            'EdDSA with a good signature by the Ed25519 key' => ['EdDSA', 'kid_okp', 'ed25519'],
            'rs256 in lowercase' => ['rs256', 'kid_rsa', 'rsa'],
            'es256 in lowercase' => ['es256', 'kid_ec', 'ecdsa'],
        ];
    }

    #[DataProvider('disallowedAlgorithmProvider')]
    public function testAuthenticateRejectsAlgorithmOutsideAllowList(string $alg, string $kid, string $signer): void
    {
        $input = self::signingInput($alg, $kid);
        $hmacHash = ['HS256' => 'sha256', 'HS384' => 'sha384', 'HS512' => 'sha512'];
        $signature = match ($signer) {
            // The attack uses the public key, which is not secret, as the
            // HMAC key.
            'hmac' => hash_hmac(
                $hmacHash[$alg],
                $input,
                openssl_pkey_get_details(self::signingKey($kid === 'kid_rsa' ? 'rsa' : 'ec'))['key'],
                true,
            ),
            'empty' => '',
            'rsa' => self::rsaSignature($input, $alg === 'RS384' ? OPENSSL_ALGO_SHA384 : OPENSSL_ALGO_SHA256),
            'ecdsa' => self::ecdsaSignature($input),
            'ecdsa_p384' => self::ecdsaSignature($input, 'p384', hash: OPENSSL_ALGO_SHA384),
            'ed25519' => sodium_crypto_sign_detached($input, sodium_crypto_sign_secretkey(self::ed25519KeyPair())),
        };

        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec'), self::jwk('p384'), self::okpJwk()]];
        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks);

        $this->assertInvalidJwt($result);
        // The allow-list stops the token before the SDK requests the JWKS.
        $this->assertCount(0, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function critHeaderProvider(): array
    {
        $extension = ['crit' => ['urn:example:ext'], 'urn:example:ext' => true];

        return [
            'RS256 token, extension that the SDK does not know' => ['RS256', $extension],
            'ES256 token, extension that the SDK does not know' => ['ES256', $extension],
            'ES256 token, b64 extension of RFC 7797' => ['ES256', ['crit' => ['b64'], 'b64' => false]],
            'RS256 token, empty list' => ['RS256', ['crit' => []]],
            'ES256 token, null' => ['ES256', ['crit' => null]],
        ];
    }

    /**
     * @param array<string, mixed> $header
     */
    #[DataProvider('critHeaderProvider')]
    public function testAuthenticateRejectsTokenWithCritHeader(string $alg, array $header): void
    {
        // The signature is good. Only the `crit` header can stop the token.
        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec')]];
        $result = $this->authenticateJwt(self::signedJwt($alg, header: $header), $jwks);

        $this->assertInvalidJwt($result);
        // The header check stops the token before the SDK requests the JWKS.
        $this->assertCount(0, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function p384KeyProvider(): array
    {
        return [
            'key with crv P-384' => [[]],
            'P-384 point with crv P-256' => [['crv' => 'P-256']],
        ];
    }

    /**
     * @param array<string, mixed> $members
     */
    #[DataProvider('p384KeyProvider')]
    public function testAuthenticateRejectsEs256TokenThatNamesP384Key(array $members): void
    {
        // ECDSA with SHA-256 by the P-384 key. The signature has 96 bytes.
        $input = self::signingInput('ES256', 'kid_p384');
        $jwt = $input . '.' . self::b64u(self::ecdsaSignature($input, 'p384'));

        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec'), self::jwk('p384', $members, ['alg'])]];
        $result = $this->authenticateJwt($jwt, $jwks, 3);

        $this->assertInvalidJwt($result);
        $this->assertLessThanOrEqual(2, count($this->requestHistory));
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string>}>
     */
    public static function jwkDeclarationMismatchProvider(): array
    {
        return [
            'EC key with use enc' => ['ES256', ['use' => 'enc'], []],
            'RSA key with use enc' => ['RS256', ['use' => 'enc'], []],
            'EC key with alg ES384' => ['ES256', ['alg' => 'ES384'], []],
            'EC key with alg RS256' => ['ES256', ['alg' => 'RS256'], []],
            'EC key with alg es256 in lowercase' => ['ES256', ['alg' => 'es256'], []],
            'RSA key with alg PS256' => ['RS256', ['alg' => 'PS256'], []],
            'RSA key with alg ES256' => ['RS256', ['alg' => 'ES256'], []],
            'RSA key with alg rs256 in lowercase' => ['RS256', ['alg' => 'rs256'], []],
            'EC key with crv P-384' => ['ES256', ['crv' => 'P-384'], []],
            'EC key with crv secp256k1' => ['ES256', ['crv' => 'secp256k1'], []],
            'EC key without crv' => ['ES256', [], ['crv']],
        ];
    }

    /**
     * @param array<string, mixed> $members
     * @param array<string> $without
     */
    #[DataProvider('jwkDeclarationMismatchProvider')]
    public function testAuthenticateRejectsKeyThatDeclaresOtherUseAlgorithmOrCurve(
        string $alg,
        array $members,
        array $without,
    ): void {
        // The signature is good, and the key material is that of the key
        // that signed the token. Only the `use`, `alg` or `crv` member of
        // the key can stop the token.
        $jwks = ['keys' => [self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members, $without)]];
        $result = $this->authenticateJwt(self::signedJwt($alg), $jwks, 3);

        $this->assertInvalidJwt($result);
        $this->assertLessThanOrEqual(2, count($this->requestHistory));
    }

    public function testAuthenticateRejectsEs256TokenWithUnknownKid(): void
    {
        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec')]];
        $result = $this->authenticateJwt(self::signedJwt('ES256', 'kid_unknown'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidEs256SignatureProvider(): array
    {
        return [
            'one bit changed' => ['tampered'],
            '63 bytes' => ['short'],
            '65 bytes, zero byte at the end' => ['long'],
            '65 bytes, zero byte at the start' => ['long_leading'],
            'the signature two times' => ['twice'],
            'DER form' => ['der'],
            'r and s exchanged' => ['exchanged'],
            'r and s are zero' => ['zero'],
        ];
    }

    #[DataProvider('invalidEs256SignatureProvider')]
    public function testAuthenticateRejectsInvalidEs256Signature(string $defect): void
    {
        $input = self::signingInput('ES256', 'kid_ec');
        $good = self::ecdsaSignature($input);
        $signature = match ($defect) {
            'tampered' => substr($good, 0, 40) . chr(ord($good[40]) ^ 0x01) . substr($good, 41),
            'short' => substr($good, 0, 63),
            'long' => $good . "\x00",
            'long_leading' => "\x00" . $good,
            'twice' => $good . $good,
            'der' => self::ecdsaSignature($input, der: true),
            'exchanged' => substr($good, 32) . substr($good, 0, 32),
            'zero' => str_repeat("\x00", 64),
        };

        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec')]];
        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The SDK found the key. The signature check stopped the token.
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    public static function es256SignatureFormProvider(): array
    {
        return [
            'r starts with a zero byte' => [0, true],
            's starts with a zero byte' => [32, true],
            'r has the high bit set' => [0, false],
            's has the high bit set' => [32, false],
        ];
    }

    #[DataProvider('es256SignatureFormProvider')]
    public function testAuthenticateAcceptsEs256SignatureForm(int $offset, bool $zeroByte): void
    {
        // The conversion to DER removes a leading zero byte from r and s,
        // and adds one when the high bit is set. ECDSA signatures are
        // random, so sign again until the signature has the necessary form.
        // A zero byte occurs in one of 256 signatures.
        $input = self::signingInput('ES256', 'kid_ec');
        $signature = null;
        for ($attempt = 0; $attempt < 20000 && $signature === null; $attempt++) {
            $candidate = self::ecdsaSignature($input);
            $byte = ord($candidate[$offset]);
            if ($zeroByte ? $byte === 0x00 : $byte >= 0x80) {
                $signature = $candidate;
            }
        }
        $this->assertNotNull($signature, 'No signature had the necessary form.');

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [self::jwk('ec')]]);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformedEcKeyProvider(): array
    {
        return [
            'x and y are absent' => ['absent'],
            'x has 31 bytes' => ['short'],
            'x has 33 bytes and y has 31 bytes' => ['moved'],
            'x is a number' => ['number'],
            'the point is not on the curve' => ['off_curve'],
            'x and y are zero' => ['zero'],
        ];
    }

    #[DataProvider('malformedEcKeyProvider')]
    public function testAuthenticateRejectsEs256TokenWhenItsKeyIsMalformed(string $defect): void
    {
        $good = self::jwk('ec');
        $x = base64_decode(strtr($good['x'], '-_', '+/'));
        $y = base64_decode(strtr($good['y'], '-_', '+/'));
        $zero = self::b64u(str_repeat("\x00", 32));
        $malformed = match ($defect) {
            'absent' => self::jwk('ec', without: ['x', 'y']),
            'short' => self::jwk('ec', ['x' => self::b64u(substr($x, 1))]),
            // The 64 bytes are those of the good point. Only the boundary
            // between x and y is in a different position.
            'moved' => self::jwk('ec', ['x' => self::b64u($x . $y[0]), 'y' => self::b64u(substr($y, 1))]),
            'number' => self::jwk('ec', ['x' => 12345]),
            'off_curve' => self::jwk('ec', ['y' => self::b64u(substr($y, 0, 31) . chr(ord($y[31]) ^ 0x01))]),
            'zero' => self::jwk('ec', ['x' => $zero, 'y' => $zero]),
        };
        $jwks = ['keys' => [$malformed, self::jwk('rsa')]];

        $result = $this->authenticateJwt(self::signedJwt('ES256'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The SDK selected the key and did not refetch the JWKS.
        $this->assertCount(1, $this->requestHistory);

        // A malformed key does not stop a token that uses a different key.
        $result = $this->authenticateJwt(self::signedJwt('RS256'), $jwks);

        $this->assertTrue($result['authenticated']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthenticateLimitsJwksRefetchesForUnknownKid(): void
    {
        // The test moves the clock of the SDK. The override must not go
        // into other tests.
        require __DIR__ . '/Fixtures/session_jwks_clock.php';

        $seal = fn (string $jwt): string => SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );
        $rs256Session = $seal(self::signedJwt('RS256'));
        $es256Session = $seal(self::signedJwt('ES256'));

        // The EC key is not in the JWKS for the first two requests.
        $oldJwks = ['keys' => [self::jwk('rsa')]];
        $newJwks = ['keys' => [self::jwk('rsa'), self::jwk('ec')]];
        $client = $this->createMockClient([
            ['status' => 200, 'body' => $oldJwks],
            ['status' => 200, 'body' => $oldJwks],
            ['status' => 200, 'body' => $newJwks],
            ['status' => 200, 'body' => $newJwks],
        ]);
        $sessionManager = $client->sessionManager();
        $authenticate = fn (string $sealed): array => $sessionManager->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
        );

        // The first request, then one refetch.
        $this->assertInvalidJwt($authenticate($es256Session));
        $this->assertCount(2, $this->requestHistory);

        // In the cooldown, an unknown kid does not start a refetch.
        \WorkOS\advanceSessionJwksClock(29);
        $this->assertInvalidJwt($authenticate($es256Session));
        $this->assertInvalidJwt($authenticate($es256Session));
        $this->assertCount(2, $this->requestHistory);

        // A token with a known kid continues to authenticate from the cache.
        $this->assertTrue($authenticate($rs256Session)['authenticated']);
        $this->assertCount(2, $this->requestHistory);

        // After the cooldown, the subsequent unknown kid starts one refetch.
        \WorkOS\advanceSessionJwksClock(1);
        $this->assertTrue($authenticate($es256Session)['authenticated']);
        $this->assertCount(3, $this->requestHistory);
    }
}
