<?php

declare(strict_types=1);
// @oagen-ignore-file
// Hand-maintained tests for the SessionManager module (H04-H07, H13).

namespace Tests;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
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

    public function testFetchJwksUsesBaseUrlOverride(): void
    {
        $client = $this->createMockClient([['status' => 200, 'body' => ['keys' => []]]]);
        $client->sessionManager()->fetchJwks('client_123', 'https://custom.workos.com/');
        $uri = $this->getLastRequest()->getUri();
        $this->assertSame('custom.workos.com', $uri->getHost());
        $this->assertSame('/sso/jwks/client_123', $uri->getPath());
    }

    public function testAuthenticateFetchesJwksFromBaseUrlArgument(): void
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

        $client = $this->createMockClient([['status' => 200, 'body' => $jwks]]);
        $result = $client->sessionManager()->authenticate(
            sessionData: $sealed,
            cookiePassword: $this->cookiePassword,
            clientId: 'client_123',
            baseUrl: 'https://custom.workos.com/',
        );

        $this->assertTrue($result['authenticated']);
        $this->assertSame('custom.workos.com', $this->getLastRequest()->getUri()->getHost());
    }

    public function testAuthenticateCachesJwksPerBaseUrl(): void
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

        $client = $this->createMockClient([
            ['status' => 200, 'body' => $jwks],
            ['status' => 200, 'body' => $jwks],
        ]);
        $sessionManager = $client->sessionManager();

        foreach (['https://one.workos.com/', 'https://two.workos.com/', 'https://one.workos.com/'] as $baseUrl) {
            $result = $sessionManager->authenticate(
                sessionData: $sealed,
                cookiePassword: $this->cookiePassword,
                clientId: 'client_123',
                baseUrl: $baseUrl,
            );
            $this->assertTrue($result['authenticated']);
        }

        $this->assertCount(2, $this->requestHistory);
        $this->assertSame('one.workos.com', $this->requestHistory[0]['request']->getUri()->getHost());
        $this->assertSame('two.workos.com', $this->requestHistory[1]['request']->getUri()->getHost());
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

    // -- Access tokens of each algorithm of the JWT library, JWKS with keys of more than one type --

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
     * The EC keys of the tests: curve name of OpenSSL, coordinate size in
     * bytes, JWK `crv`, and JWS `alg`.
     */
    private const EC_KEYS = [
        'ec' => ['prime256v1', 32, 'P-256', 'ES256'],
        'p384' => ['secp384r1', 48, 'P-384', 'ES384'],
        'k256' => ['secp256k1', 32, 'secp256k1', 'ES256K'],
    ];

    /**
     * The RSA keys of the tests and their size in bits.
     */
    private const RSA_KEYS = ['rsa' => 2048, 'rsa1024' => 1024, 'rsa3072' => 3072, 'rsa4096' => 4096];

    /**
     * @param string $name A key of {@see RSA_KEYS} or of {@see EC_KEYS}.
     */
    private static function signingKey(string $name): \OpenSSLAsymmetricKey
    {
        return self::$signingKeys[$name] ??= openssl_pkey_new(
            isset(self::RSA_KEYS[$name])
                ? ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => self::RSA_KEYS[$name]]
                : ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => self::EC_KEYS[$name][0]],
        );
    }

    private static function ed25519KeyPair(): string
    {
        return self::$ed25519KeyPair ??= sodium_crypto_sign_keypair();
    }

    /**
     * The public JWK of a signing key. Its `kid` is `kid_<name>`.
     *
     * @param string $name A key of {@see RSA_KEYS} or of {@see EC_KEYS}.
     * @param array<string, mixed> $members Members to add or to replace.
     * @param array<string> $without Members to remove.
     * @return array<string, mixed>
     */
    private static function jwk(string $name, array $members = [], array $without = []): array
    {
        $details = openssl_pkey_get_details(self::signingKey($name));

        if (isset(self::RSA_KEYS[$name])) {
            $jwk = [
                'kty' => 'RSA',
                'kid' => 'kid_' . $name,
                'alg' => 'RS256',
                'use' => 'sig',
                'n' => self::b64u($details['rsa']['n']),
                'e' => self::b64u($details['rsa']['e']),
            ];
        } else {
            // OpenSSL removes leading zero bytes. A JWK coordinate has the
            // full width of the curve.
            [, $size, $crv, $alg] = self::EC_KEYS[$name];
            $jwk = [
                'kty' => 'EC',
                'kid' => 'kid_' . $name,
                'alg' => $alg,
                'use' => 'sig',
                'crv' => $crv,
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
     * An RSASSA-PKCS1-v1_5 signature by an RSA key.
     *
     * @param string $name A key of {@see RSA_KEYS}.
     */
    private static function rsaSignature(string $data, int $hash = OPENSSL_ALGO_SHA256, string $name = 'rsa'): string
    {
        openssl_sign($data, $signature, self::signingKey($name), $hash);

        return $signature;
    }

    /**
     * An ECDSA signature by an EC key: the JWS form `r || s`, or the DER
     * form that OpenSSL writes when `$der` is true.
     *
     * @param string $name A key of {@see EC_KEYS}.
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
        $size = self::EC_KEYS[$name][1];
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
        return $this->authenticateJwtWithJwksSequence($jwt, array_fill(0, $jwksResponses, $jwks));
    }

    /**
     * Authenticate a sealed session that holds `$jwt`. The mock client has
     * one response for each JWKS of `$jwksSequence`, in that sequence. The
     * session check must not raise a PHP warning or notice.
     *
     * @param list<array<string, mixed>> $jwksSequence
     * @return array<string, mixed>
     */
    private function authenticateJwtWithJwksSequence(string $jwt, array $jwksSequence): array
    {
        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );
        $client = $this->createMockClient(
            array_map(static fn (array $jwks): array => ['status' => 200, 'body' => $jwks], $jwksSequence),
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
    public static function rsaAndEcTokenProvider(): array
    {
        return [
            'RS256' => ['RS256'],
            'ES256' => ['ES256'],
        ];
    }

    #[DataProvider('rsaAndEcTokenProvider')]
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
            // A key type that the JWT library does not know, with members
            // of unusual types.
            [
                'kty' => 'FUTURE',
                'kid' => 'kid_future',
                'alg' => 'FUTURE-1',
                'n' => 12,
                'x' => true,
                'params' => ['a' => 1],
                'list' => [1, 2],
            ],
            // A P-384 key.
            self::jwk('p384'),
            // A key with no `alg` member. The SDK does not use it.
            self::jwk('k256', without: ['alg']),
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
            'RSA key without use' => ['RS256', [], ['use']],
            'RSA key with null use' => ['RS256', ['use' => null], []],
            'EC key with x5c and x5t#S256' => ['ES256', $x5, []],
            'EC key without x5c and x5t#S256' => ['ES256', [], []],
            'EC key without use' => ['ES256', [], ['use']],
            'EC key with null use' => ['ES256', ['use' => null], []],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string>}>
     */
    public static function jwkWithoutAlgProvider(): array
    {
        return [
            'RSA key without alg' => ['RS256', [], ['alg']],
            'RSA key with kty, kid, n and e only' => ['RS256', [], ['alg', 'use']],
            'RSA key with null alg and null use' => ['RS256', ['alg' => null, 'use' => null], []],
            'EC key without alg' => ['ES256', [], ['alg']],
            'EC key with kty, kid, crv, x and y only' => ['ES256', [], ['alg', 'use']],
            'EC key with null alg and null use' => ['ES256', ['alg' => null, 'use' => null], []],
        ];
    }

    /**
     * @param array<string, mixed> $members
     * @param array<string> $without
     */
    #[DataProvider('jwkWithoutAlgProvider')]
    public function testAuthenticateRejectsTokenWhenItsKeyHasNoAlgMember(string $alg, array $members, array $without): void
    {
        // The signature is good. The JWT library needs the algorithm of
        // each key, so a key with no `alg` member is not a candidate.
        $jwk = self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members, $without);

        $result = $this->authenticateJwt(self::signedJwt($alg), ['keys' => [$jwk]], 3);

        $this->assertInvalidJwt($result);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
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

        // The keys have no `alg` member, so they are not candidates. Three
        // responses are available: the SDK can refetch the JWKS one time,
        // and a result that comes from an empty mock queue is not possible.
        $jwks = ['keys' => [self::jwk('rsa', without: ['alg']), self::jwk('ec', without: ['alg'])]];
        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks, 3);

        $this->assertInvalidJwt($result);
        $this->assertLessThanOrEqual(2, count($this->requestHistory));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function unsignedMacAndUnknownAlgorithmProvider(): array
    {
        return [
            'HS256 keyed with the RSA public key' => ['HS256', 'kid_rsa', 'hmac'],
            'HS256 keyed with the EC public key' => ['HS256', 'kid_ec', 'hmac'],
            'HS384 keyed with the RSA public key' => ['HS384', 'kid_rsa', 'hmac'],
            'HS512 keyed with the RSA public key' => ['HS512', 'kid_rsa', 'hmac'],
            'none without a signature' => ['none', 'kid_rsa', 'empty'],
            'None without a signature' => ['None', 'kid_rsa', 'empty'],
            'NONE without a signature' => ['NONE', 'kid_ec', 'empty'],
            'nOnE without a signature' => ['nOnE', 'kid_rsa', 'empty'],
            'none with an RSA signature' => ['none', 'kid_rsa', 'rsa'],
            'rs256 in lowercase' => ['rs256', 'kid_rsa', 'rsa'],
            'es256 in lowercase' => ['es256', 'kid_ec', 'ecdsa'],
            'a name that no library has' => ['WORKOS-TEST-1', 'kid_rsa', 'rsa'],
        ];
    }

    #[DataProvider('unsignedMacAndUnknownAlgorithmProvider')]
    public function testAuthenticateRejectsUnsignedMacAndUnknownAlgorithm(string $alg, string $kid, string $signer): void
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
            'rsa' => self::rsaSignature($input),
            'ecdsa' => self::ecdsaSignature($input),
        };

        $jwks = ['keys' => [self::jwk('rsa'), self::jwk('ec'), self::jwk('p384'), self::okpJwk()]];
        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks);

        $this->assertInvalidJwt($result);
        // The header check stops the token before the SDK requests the JWKS.
        $this->assertCount(0, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function keyAlgorithmProvider(): array
    {
        return [
            'RS384, RSA key with alg RS384' => ['RS384', 'rsa'],
            'RS512, RSA key with alg RS512' => ['RS512', 'rsa'],
            'ES384, P-384 key' => ['ES384', 'p384'],
            'ES256K, secp256k1 key' => ['ES256K', 'k256'],
            'EdDSA, Ed25519 key' => ['EdDSA', 'okp'],
        ];
    }

    #[DataProvider('keyAlgorithmProvider')]
    public function testAuthenticateAcceptsAlgorithmOfTheKey(string $alg, string $name): void
    {
        // The session verifier names no algorithm. The `alg` member of the
        // key and the JWT library decide.
        $input = self::signingInput($alg, 'kid_' . $name);
        $hash = [
            'RS384' => OPENSSL_ALGO_SHA384,
            'RS512' => OPENSSL_ALGO_SHA512,
            'ES384' => OPENSSL_ALGO_SHA384,
            'ES256K' => OPENSSL_ALGO_SHA256,
        ];
        [$jwk, $signature] = match ($name) {
            'rsa' => [self::jwk('rsa', ['alg' => $alg]), self::rsaSignature($input, $hash[$alg])],
            'okp' => [
                self::okpJwk(),
                sodium_crypto_sign_detached($input, sodium_crypto_sign_secretkey(self::ed25519KeyPair())),
            ],
            default => [self::jwk($name), self::ecdsaSignature($input, $name, hash: $hash[$alg])],
        };

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [self::jwk('ec'), $jwk]]);

        $this->assertTrue($result['authenticated']);
        $this->assertSame('session_test', $result['session_id']);
        $this->assertCount(1, $this->requestHistory);
    }

    public function testSessionVerifierNamesNoAlgorithmOfJwtLibrary(): void
    {
        // The session verifier has no list of permitted algorithm names.
        // Thus its source file has no algorithm name of the table of the
        // JWT library. Other files of the SDK have algorithm names, but
        // only as data of the API.
        $source = file_get_contents((new \ReflectionClass(SessionManager::class))->getFileName());

        foreach (array_keys(JWT::$supported_algs) as $alg) {
            $this->assertFalse(str_contains($source, (string) $alg), "The session verifier names {$alg}.");
        }
    }

    public function testComposerManifestPermitsNoJwtLibraryReleaseBefore705(): void
    {
        // The manifest must permit no release of the JWT library before
        // release 7.0.5. There are two reasons.
        // - Releases 7.0.0 and 7.0.1 have no minimum key size when they
        //   verify a signature. They verify an RS256 token of an RSA key
        //   below 2048 bits. They also verify an ES384 token of a P-256
        //   key.
        // - Releases 7.0.0 to 7.0.4 write an RSA modulus as a negative DER
        //   INTEGER when its first byte has the high bit set. Each RSA key
        //   of 2048, 3072 or 4096 bits has such a modulus. OpenSSL 4 does
        //   not read a key with such an INTEGER. Thus, with these releases
        //   and OpenSSL 4, no token of such a key verifies.
        // The test accepts only caret ranges, each with a version number
        // that is 7.0.5 or later.
        $manifest = json_decode(file_get_contents(dirname(__DIR__) . '/composer.json'), true);
        $constraint = $manifest['require']['firebase/php-jwt'];

        $this->assertTrue(
            self::hasOnlyCaretRangesFrom705($constraint),
            "The constraint {$constraint} must have only caret ranges of release 7.0.5 or later.",
        );
    }

    /**
     * Tell if the Composer constraint `$constraint` has only caret ranges,
     * each with a version number that is 7.0.5 or later.
     *
     * A caret range permits no stable release before its version number.
     * Thus a constraint with the result true permits no stable release
     * before release 7.0.5. The result is false for each other form of
     * constraint. For example, a constraint that has only an upper limit
     * permits each release before that limit.
     */
    private static function hasOnlyCaretRangesFrom705(string $constraint): bool
    {
        if (preg_match('/^\^\d+(?:\.\d+)*(?:\s*\|\|?\s*\^\d+(?:\.\d+)*)*$/D', $constraint) !== 1) {
            return false;
        }
        preg_match_all('/\d+(?:\.\d+)*/', $constraint, $versions);
        foreach ($versions[0] as $version) {
            if (version_compare($version, '7.0.5', '<')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function jwtLibraryConstraintProvider(): array
    {
        return [
            'caret range of release 7.0.5' => ['^7.0.5', true],
            'caret range of a later release' => ['^7.1', true],
            'two caret ranges' => ['^7.0.5 || ^8.0', true],
            'two caret ranges with one bar and no space' => ['^7.0.5|^8.0', true],
            'caret range of an earlier release' => ['^7.0.2', false],
            'caret range of the major version' => ['^7', false],
            'two caret ranges, one of an earlier release' => ['^7.0.5 || ^7.0.2', false],
            'only an upper limit' => ['<8', false],
            'only an upper limit that includes its version' => ['<=7.2.2', false],
            'caret range, then an upper limit' => ['^7.0.5 || <8', false],
            'upper limit, then a caret range' => ['<8 || ^7.0.5', false],
            'lower limit of an earlier release' => ['>=7.0.2 <7.3', false],
            'lower limit that is not a caret range' => ['>=7.0.5', false],
            'each release' => ['*', false],
        ];
    }

    #[DataProvider('jwtLibraryConstraintProvider')]
    public function testFloorCheckAcceptsOnlyCaretRangesFromJwtLibraryRelease705(string $constraint, bool $expected): void
    {
        // The check of the manifest test must accept only caret ranges,
        // each with a version number that is 7.0.5 or later.
        $this->assertSame($expected, self::hasOnlyCaretRangesFrom705($constraint));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rsaKeySizeProvider(): array
    {
        return [
            'RSA 2048 bits' => ['rsa'],
            'RSA 3072 bits' => ['rsa3072'],
            'RSA 4096 bits' => ['rsa4096'],
        ];
    }

    #[DataProvider('rsaKeySizeProvider')]
    public function testAuthenticateAcceptsRs256TokenForEachRsaKeySize(string $name): void
    {
        $input = self::signingInput('RS256', 'kid_' . $name);
        $jwt = $input . '.' . self::b64u(self::rsaSignature($input, name: $name));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk($name)]]);

        $this->assertTrue($result['authenticated']);
    }

    public function testAuthenticateRejectsRs256TokenOfRsaKeyBelow2048Bits(): void
    {
        // For an algorithm whose name starts with RS, the JWT library has a
        // minimum RSA key size of 2048 bits. The library has no minimum
        // key size for its RSASSA-PSS algorithm.
        $input = self::signingInput('RS256', 'kid_rsa1024');
        $jwt = $input . '.' . self::b64u(self::rsaSignature($input, name: 'rsa1024'));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk('rsa1024')]]);

        $this->assertInvalidJwt($result);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function tokenAlgNotKeyAlgProvider(): array
    {
        return [
            'RS384 with a good signature, key with alg RS256' => ['RS384', 'RS256', OPENSSL_ALGO_SHA384],
            'RS256 with a good signature, key with alg RS384' => ['RS256', 'RS384', OPENSSL_ALGO_SHA256],
            'PS256 header with an RSA signature, key with alg RS256' => ['PS256', 'RS256', OPENSSL_ALGO_SHA256],
            'PS256 header with an RSA signature, key with alg PS256' => ['PS256', 'PS256', OPENSSL_ALGO_SHA256],
        ];
    }

    #[DataProvider('tokenAlgNotKeyAlgProvider')]
    public function testAuthenticateRejectsTokenAlgThatTheKeyCannotVerify(string $alg, string $keyAlg, int $hash): void
    {
        $input = self::signingInput($alg, 'kid_rsa');
        $jwt = $input . '.' . self::b64u(self::rsaSignature($input, $hash));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk('rsa', ['alg' => $keyAlg])]], 3);

        $this->assertInvalidJwt($result);
        $this->assertLessThanOrEqual(2, count($this->requestHistory));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function otherAlgMemberProvider(): array
    {
        return [
            'alg of the same family with another hash' => ['RS384'],
            'alg in lowercase' => ['rs256'],
            'alg with a space at the end' => ['RS256 '],
            'alg is true' => [true],
            'alg is a list' => [['RS256']],
        ];
    }

    #[DataProvider('otherAlgMemberProvider')]
    public function testAuthenticateDoesNotSelectKeyWithOtherAlgMember(mixed $keyAlg): void
    {
        // The signature is good. The `alg` member of the key is not equal
        // to the `alg` of the token, so the key is not a candidate.
        $jwks = ['keys' => [self::jwk('rsa', ['alg' => $keyAlg])]];

        $result = $this->authenticateJwt(self::signedJwt('RS256'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function inexactKidOrUseProvider(): array
    {
        return [
            'kid is the number 123' => [['kid' => 123]],
            'use is true' => [['use' => true]],
            'use is SIG in uppercase' => [['use' => 'SIG']],
        ];
    }

    /**
     * @param array<string, mixed> $members
     */
    #[DataProvider('inexactKidOrUseProvider')]
    public function testAuthenticateComparesKidAndUseExactly(array $members): void
    {
        // The signature is good, and the token has the kid "123".
        $jwks = ['keys' => [self::jwk('rsa', $members + ['kid' => '123'])]];

        $result = $this->authenticateJwt(self::signedJwt('RS256', '123'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function macAlgorithmOnPublicKeyProvider(): array
    {
        return [
            'HS256, P-256 key with alg HS256' => ['HS256', 'ec'],
            'HS384, P-256 key with alg HS384' => ['HS384', 'ec'],
            'HS512, P-256 key with alg HS512' => ['HS512', 'ec'],
            'HS256, P-384 key with alg HS256' => ['HS256', 'p384'],
            'HS256, Ed25519 key with alg HS256' => ['HS256', 'okp'],
            'HS256, RSA key with alg HS256' => ['HS256', 'rsa'],
        ];
    }

    #[DataProvider('macAlgorithmOnPublicKeyProvider')]
    public function testAuthenticateRejectsMacTokenWhenPublicKeyDeclaresMacAlgorithm(string $alg, string $name): void
    {
        // The key in the JWKS declares a MAC algorithm. The secret of the
        // token is the text that the JWT library makes from that public key.
        $jwk = ['alg' => $alg] + ($name === 'okp' ? self::okpJwk() : self::jwk($name));
        $material = JWK::parseKey($jwk)->getKeyMaterial();
        $secret = is_string($material) ? $material : openssl_pkey_get_details($material)['key'];

        $input = self::signingInput($alg, $jwk['kid']);
        $hash = ['HS256' => 'sha256', 'HS384' => 'sha384', 'HS512' => 'sha512'][$alg];
        $jwt = $input . '.' . self::b64u(hash_hmac($hash, $input, $secret, true));

        $result = $this->authenticateJwt($jwt, ['keys' => [$jwk]]);

        $this->assertInvalidJwt($result);
        $this->assertCount(0, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function octEntryProvider(): array
    {
        return [
            'HS256 token, oct entry with alg HS256' => ['hmac', 'HS256', 0],
            'HS384 token, oct entry with alg HS384' => ['hmac', 'HS384', 0],
            'HS512 token, oct entry with alg HS512' => ['hmac', 'HS512', 0],
            'ES256 token, oct entry that holds the EC public key' => ['ec', 'ES256', 2],
            'EdDSA token, oct entry that holds the Ed25519 public key' => ['okp', 'EdDSA', 2],
        ];
    }

    #[DataProvider('octEntryProvider')]
    public function testAuthenticateNeverUsesOctEntry(string $form, string $alg, int $requests): void
    {
        // Each oct entry has the `kid` and the `alg` of the token. The
        // token verifies if the JWT library gets the entry.
        $secret = random_bytes(64);
        $k = match ($form) {
            'hmac' => $secret,
            'ec' => JWK::parseKey(self::jwk('ec'))->getKeyMaterial(),
            'okp' => JWK::parseKey(self::okpJwk())->getKeyMaterial(),
        };
        $input = self::signingInput($alg, 'kid_oct');
        $hmacHash = ['HS256' => 'sha256', 'HS384' => 'sha384', 'HS512' => 'sha512'];
        $signature = match ($form) {
            'hmac' => hash_hmac($hmacHash[$alg], $input, $secret, true),
            'ec' => self::ecdsaSignature($input),
            'okp' => sodium_crypto_sign_detached($input, sodium_crypto_sign_secretkey(self::ed25519KeyPair())),
        };
        $jwks = ['keys' => [
            ['kty' => 'oct', 'kid' => 'kid_oct', 'alg' => $alg, 'use' => 'sig', 'k' => self::b64u($k)],
            self::jwk('rsa'),
        ]];

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), $jwks, 3);

        $this->assertInvalidJwt($result);
        // A MAC token makes no JWKS request. For the other tokens, the oct
        // entry is not a candidate: the first request, then one refetch.
        $this->assertCount($requests, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function privateMemberProvider(): array
    {
        return [
            'RSA key with d, p, q, dp, dq and qi' => ['RS256'],
            'EC key with d' => ['ES256'],
            'Ed25519 key with d' => ['EdDSA'],
        ];
    }

    #[DataProvider('privateMemberProvider')]
    public function testAuthenticateUsesOnlyPublicMembersOfKey(string $alg): void
    {
        // The JWT library does not import an entry with a `d` member. The
        // SDK gives the public members only.
        if ($alg === 'EdDSA') {
            $secretKey = sodium_crypto_sign_secretkey(self::ed25519KeyPair());
            $input = self::signingInput('EdDSA', 'kid_okp');
            $jwt = $input . '.' . self::b64u(sodium_crypto_sign_detached($input, $secretKey));
            $jwk = self::okpJwk() + ['d' => self::b64u(substr($secretKey, 0, 32))];

            $this->assertTrue($this->authenticateJwt($jwt, ['keys' => [$jwk]])['authenticated']);

            return;
        }
        if ($alg === 'RS256') {
            $rsa = openssl_pkey_get_details(self::signingKey('rsa'))['rsa'];
            $private = [
                'd' => self::b64u($rsa['d']),
                'p' => self::b64u($rsa['p']),
                'q' => self::b64u($rsa['q']),
                'dp' => self::b64u($rsa['dmp1']),
                'dq' => self::b64u($rsa['dmq1']),
                'qi' => self::b64u($rsa['iqmp']),
            ];
            $jwk = self::jwk('rsa', $private);
        } else {
            $jwk = self::jwk('ec', ['d' => self::b64u(openssl_pkey_get_details(self::signingKey('ec'))['ec']['d'])]);
        }

        $result = $this->authenticateJwt(self::signedJwt($alg), ['keys' => [$jwk]]);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: int}>
     */
    public static function declaredAlgOfOtherKeyTypeProvider(): array
    {
        // The JWT library keeps an Ed25519 key as text. That text is not a
        // key for OpenSSL, so the entry is not a key of an OpenSSL
        // algorithm. The library keeps an EC key as a PEM text. That text
        // has line breaks, so the entry is not a key of an algorithm that
        // is not of the OpenSSL family. For these entries, the JWKS has no
        // key for the token: the first request, then one refetch. Each
        // other entry is a key that cannot verify the token.
        return [
            'RS256 token, RSA signature, EC key with alg RS256' => ['RS256', 'ec', 'rsa', 1],
            'RS256 token, DER ECDSA signature, EC key with alg RS256' => ['RS256', 'ec', 'ecdsa_der', 1],
            'RS256 token, RSA signature, Ed25519 key with alg RS256' => ['RS256', 'okp', 'rsa', 2],
            'ES256 token, raw ECDSA signature, RSA key with alg ES256' => ['ES256', 'rsa', 'ecdsa_raw', 1],
            'ES256 token, RSA signature, RSA key with alg ES256' => ['ES256', 'rsa', 'rsa', 1],
            'ES256 token, raw ECDSA signature, Ed25519 key with alg ES256' => ['ES256', 'okp', 'ecdsa_raw', 2],
            'EdDSA token, Ed25519 signature, RSA key with alg EdDSA' => ['EdDSA', 'rsa', 'ed25519', 1],
            'EdDSA token, Ed25519 signature, EC key with alg EdDSA' => ['EdDSA', 'ec', 'ed25519', 2],
        ];
    }

    #[DataProvider('declaredAlgOfOtherKeyTypeProvider')]
    public function testAuthenticateRejectsKeyOfOtherTypeThatDeclaresTokenAlg(
        string $alg,
        string $name,
        string $signer,
        int $requests,
    ): void {
        // The key declares the algorithm of the token, so the SDK selects
        // it. Only the key type can stop the token.
        $jwk = ['alg' => $alg] + ($name === 'okp' ? self::okpJwk() : self::jwk($name));
        $input = self::signingInput($alg, $jwk['kid']);
        $signature = match ($signer) {
            'rsa' => self::rsaSignature($input),
            'ecdsa_der' => self::ecdsaSignature($input, der: true),
            'ecdsa_raw' => self::ecdsaSignature($input),
            'ed25519' => sodium_crypto_sign_detached($input, sodium_crypto_sign_secretkey(self::ed25519KeyPair())),
        };

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [$jwk]], 3);

        $this->assertInvalidJwt($result);
        $this->assertCount($requests, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function ecdsaAlgorithmOnCurveOfOtherSizeProvider(): array
    {
        return [
            'ES256 token, P-384 key with alg ES256' => ['ES256', 'p384', OPENSSL_ALGO_SHA256],
            'ES256K token, P-384 key with alg ES256K' => ['ES256K', 'p384', OPENSSL_ALGO_SHA256],
            'ES384 token, P-256 key with alg ES384' => ['ES384', 'ec', OPENSSL_ALGO_SHA384],
            'ES384 token, secp256k1 key with alg ES384' => ['ES384', 'k256', OPENSSL_ALGO_SHA384],
        ];
    }

    #[DataProvider('ecdsaAlgorithmOnCurveOfOtherSizeProvider')]
    public function testAuthenticateRejectsEcdsaAlgorithmOnCurveOfOtherSize(string $alg, string $name, int $hash): void
    {
        // The key in the JWKS declares the algorithm of the token. The
        // signature is a good ECDSA signature by that key, with the hash of
        // the algorithm. The JWT library has only a minimum key size, so it
        // verifies the first two rows. RFC 7518 and RFC 8812 do not permit
        // these pairs. The SDK compares the size of the hash with the size
        // of the curve.
        $input = self::signingInput($alg, 'kid_' . $name);
        $jwt = $input . '.' . self::b64u(self::ecdsaSignature($input, $name, hash: $hash));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk($name, ['alg' => $alg])]], 3);

        $this->assertInvalidJwt($result);
        // The entry is not a key of its algorithm. Thus the JWKS has no key
        // for the token: the first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ecdsaAlgorithmOnCurveOfSameSizeProvider(): array
    {
        return [
            'ES256 token, secp256k1 key with alg ES256' => ['ES256', 'k256'],
            'ES256K token, P-256 key with alg ES256K' => ['ES256K', 'ec'],
        ];
    }

    #[DataProvider('ecdsaAlgorithmOnCurveOfSameSizeProvider')]
    public function testAuthenticateDoesNotBindEcdsaAlgorithmToCurveOfSameSize(string $alg, string $name): void
    {
        // This test records a gap of the JWT library that stays open. The
        // key in the JWKS declares the algorithm of a different curve of
        // the same size. RFC 7518 and RFC 8812 do not permit these pairs,
        // but the library verifies them. The session verifier has no list
        // of algorithm names, and a check of sizes cannot find the
        // difference. Only the owner of the private key of a published key
        // can make such a token. If this test fails, the library has a new
        // check: change the expectation to a rejection.
        $input = self::signingInput($alg, 'kid_' . $name);
        $jwt = $input . '.' . self::b64u(self::ecdsaSignature($input, $name));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk($name, ['alg' => $alg])]]);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function sharedKidAndAlgProvider(): array
    {
        return [
            'RS256 token, AKP entry first' => ['RS256', 'akp'],
            'RS256 token, entry of an unknown type first' => ['RS256', 'future'],
            'RS256 token, malformed RSA key first' => ['RS256', 'bad_rsa'],
            'RS256 token, P-256 key first' => ['RS256', 'ec'],
            'RS256 token, Ed25519 key first' => ['RS256', 'okp'],
            'RS256 token, RSA key of a different key pair first' => ['RS256', 'rsa3072'],
            'ES256 token, P-384 key first' => ['ES256', 'p384'],
            'ES256 token, entry with crv P-521 first' => ['ES256', 'p521'],
            'ES256 token, RSA key first' => ['ES256', 'rsa'],
        ];
    }

    #[DataProvider('sharedKidAndAlgProvider')]
    public function testAuthenticateUsesNextKeyWithKidAndAlgOfToken(string $alg, string $first): void
    {
        // The first entry has the `kid` and the `alg` member of the good
        // key, but the JWT library cannot verify the token with it. That
        // entry must not stop the good key.
        $members = ['kid' => 'kid_shared', 'alg' => $alg];
        $entry = match ($first) {
            'akp' => $members + ['kty' => 'AKP', 'use' => 'sig', 'pub' => self::b64u(random_bytes(1312))],
            'future' => $members + ['kty' => 'FUTURE', 'x' => true],
            'bad_rsa' => self::jwk('rsa', $members + ['n' => []]),
            'okp' => $members + self::okpJwk(),
            'p521' => self::jwk('ec', $members + ['crv' => 'P-521']),
            default => self::jwk($first, $members),
        };
        $good = self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members);

        $result = $this->authenticateJwt(self::signedJwt($alg, 'kid_shared'), ['keys' => [$entry, $good]]);

        $this->assertTrue($result['authenticated']);
        $this->assertCount(1, $this->requestHistory);
    }

    public function testAuthenticateRejectsTokenWhenNoKeyWithItsKidAndAlgVerifies(): void
    {
        // The two entries have the `kid` and the `alg` of the token. The
        // library cannot import the first entry. The second entry is the
        // key of a different key pair.
        $members = ['kid' => 'kid_shared', 'alg' => 'RS256'];
        $jwks = ['keys' => [
            $members + ['kty' => 'FUTURE', 'x' => true],
            self::jwk('rsa3072', $members),
        ]];

        $result = $this->authenticateJwt(self::signedJwt('RS256', 'kid_shared'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The library imports the second entry, so the SDK does not refetch
        // the JWKS.
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function jwksWithoutKeyListProvider(): array
    {
        return [
            'no keys member' => [['other' => 1]],
            'keys is null' => [['keys' => null]],
            'keys is a string' => [['keys' => 'kid_rsa']],
            'keys is a number' => [['keys' => 7]],
            'keys is an empty list' => [['keys' => []]],
        ];
    }

    /**
     * @param array<string, mixed> $jwks
     */
    #[DataProvider('jwksWithoutKeyListProvider')]
    public function testAuthenticateRejectsTokenWhenJwksHasNoKeyList(array $jwks): void
    {
        $result = $this->authenticateJwt(self::signedJwt('RS256'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function keyHeaderMemberProvider(): array
    {
        return [
            'token of the published key' => [true],
            'token of the key in the header' => [false],
        ];
    }

    #[DataProvider('keyHeaderMemberProvider')]
    public function testAuthenticateIgnoresKeyMembersOfTokenHeader(bool $signedByPublishedKey): void
    {
        // The header has a key of the sender (the `rsa3072` key) and
        // locations of keys. The SDK uses only the JWKS of WorkOS.
        $header = [
            'jwk' => self::jwk('rsa3072', ['kid' => 'kid_rsa']),
            'jku' => 'https://sender.example.com/jwks',
            'x5u' => 'https://sender.example.com/certificate',
            'x5c' => ['bm90IGEgY2VydGlmaWNhdGU='],
        ];
        $input = self::signingInput('RS256', 'kid_rsa', $header);
        $signature = self::rsaSignature($input, name: $signedByPublishedKey ? 'rsa' : 'rsa3072');

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [self::jwk('rsa')]]);

        $this->assertSame($signedByPublishedKey, $result['authenticated']);
        $this->assertCount(1, $this->requestHistory);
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
            'RSA key with an empty use' => ['RS256', ['use' => ''], []],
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
            'number' => self::jwk('ec', ['x' => 12345]),
            'off_curve' => self::jwk('ec', ['y' => self::b64u(substr($y, 0, 31) . chr(ord($y[31]) ^ 0x01))]),
            'zero' => self::jwk('ec', ['x' => $zero, 'y' => $zero]),
        };
        $jwks = ['keys' => [$malformed, self::jwk('rsa')]];

        $result = $this->authenticateJwt(self::signedJwt('ES256'), $jwks, 3);

        $this->assertInvalidJwt($result);
        // The JWT library cannot import an EC entry with no x and y members.
        // OpenSSL cannot load the key of each other entry. Thus the JWKS
        // has no key for the token: the first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);

        // A malformed key does not stop a token that uses a different key.
        $result = $this->authenticateJwt(self::signedJwt('RS256'), $jwks);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function keyThatLibraryCannotImportProvider(): array
    {
        // The library makes a key from the entry whose x member has 300
        // bytes, but OpenSSL cannot load that key. The library cannot
        // import each other entry.
        return [
            'RSA key, n is a list' => ['RS256', ['n' => []]],
            'RSA key, e is a list' => ['RS256', ['e' => ['AQAB']]],
            'EC key, crv is a list' => ['ES256', ['crv' => ['P-256']]],
            'EC key, x is a list' => ['ES256', ['x' => ['a']]],
            'EC key, x has 300 bytes' => ['ES256', ['x' => self::b64u(str_repeat("\x01", 300))]],
            'EC key, curve that has no ES256 key' => ['ES256', ['crv' => 'P-521']],
            'EC key, curve that the library does not know' => ['ES256', ['crv' => 'brainpoolP256r1']],
            'key of a type that the library does not know' => ['RS256', ['kty' => 'FUTURE']],
            'key with no kty member' => ['RS256', ['kty' => null]],
        ];
    }

    /**
     * @param array<string, mixed> $members
     */
    #[DataProvider('keyThatLibraryCannotImportProvider')]
    public function testAuthenticateRejectsTokenWhenLibraryCannotImportItsKey(string $alg, array $members): void
    {
        // The signature is good. For some of these keys, the JWT library
        // raises an error that is not an exception, or a PHP notice.
        $jwk = self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members);

        $result = $this->authenticateJwt(self::signedJwt($alg), ['keys' => [$jwk]], 3);

        $this->assertInvalidJwt($result);
        // The JWKS has no key for the token: the first request, then one
        // refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string>}>
     */
    public static function entryThatLibraryCannotImportProvider(): array
    {
        return [
            'RS256 token, AKP entry' => ['RS256', ['kty' => 'AKP', 'pub' => 'AAAA'], ['n', 'e', 'use']],
            'RS256 token, entry of a type that the library does not know' => ['RS256', ['kty' => 'FUTURE'], []],
            'RS256 token, entry with no kty member' => ['RS256', [], ['kty']],
            'RS256 token, RSA entry with no n member' => ['RS256', [], ['n']],
            'RS256 token, RSA entry, n is a list' => ['RS256', ['n' => []], []],
            'ES256 token, EC entry with crv P-521' => ['ES256', ['crv' => 'P-521'], []],
            'ES256 token, EC entry with a crv that the library does not know' => [
                'ES256',
                ['crv' => 'brainpoolP256r1'],
                [],
            ],
            'ES256 token, EC entry, crv is a list' => ['ES256', ['crv' => ['P-256']], []],
            'ES256 token, EC entry with no crv member' => ['ES256', [], ['crv']],
            'ES256 token, EC entry with no x and y members' => ['ES256', [], ['x', 'y']],
        ];
    }

    /**
     * @param array<string, mixed> $members
     * @param array<string> $without
     */
    #[DataProvider('entryThatLibraryCannotImportProvider')]
    public function testAuthenticateRefetchesJwksWhenLibraryCannotImportEntryForToken(
        string $alg,
        array $members,
        array $without,
    ): void {
        // The cached JWKS has one entry with the `kid` and the `alg` of the
        // token. The JWT library cannot import that entry, so the JWKS has
        // no key for the token. The JWKS of the refetch has the good key.
        $name = $alg === 'RS256' ? 'rsa' : 'ec';
        $jwksSequence = [
            ['keys' => [self::jwk($name, $members, $without)]],
            ['keys' => [self::jwk($name)]],
        ];

        $result = $this->authenticateJwtWithJwksSequence(self::signedJwt($alg), $jwksSequence);

        $this->assertTrue($result['authenticated']);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function entryThatIsNotKeyOfItsAlgorithmProvider(): array
    {
        return [
            'ES256 token, P-384 key with alg ES256' => ['ES256', 'p384'],
            'ES256 token, Ed25519 key with alg ES256' => ['ES256', 'okp'],
            'RS256 token, Ed25519 key with alg RS256' => ['RS256', 'okp'],
        ];
    }

    #[DataProvider('entryThatIsNotKeyOfItsAlgorithmProvider')]
    public function testAuthenticateRefetchesJwksWhenEntryIsNotKeyOfItsAlgorithm(string $alg, string $name): void
    {
        // The cached JWKS has one entry with the `kid` and the `alg` of the
        // token. The JWT library imports the entry, but the SDK finds that
        // the key cannot be a key of that algorithm. The curve of the P-384
        // key does not have the size of the hash. The library keeps the
        // Ed25519 key as text, and that text is not a key for OpenSSL. Thus
        // the JWKS has no key for the token. The JWKS of the refetch has
        // the good key.
        $members = ['kid' => 'kid_shared', 'alg' => $alg];
        $jwksSequence = [
            ['keys' => [$name === 'okp' ? $members + self::okpJwk() : self::jwk($name, $members)]],
            ['keys' => [self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members)]],
        ];

        $result = $this->authenticateJwtWithJwksSequence(self::signedJwt($alg, 'kid_shared'), $jwksSequence);

        $this->assertTrue($result['authenticated']);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function ecEntryThatOpensslCannotLoadProvider(): array
    {
        $zero = self::b64u(str_repeat("\x00", 32));

        return [
            'P-256 point, crv P-384' => [['crv' => 'P-384']],
            'P-256 point, crv secp256k1' => [['crv' => 'secp256k1']],
            'x and y are zero' => [['x' => $zero, 'y' => $zero]],
            'x has 300 bytes' => [['x' => self::b64u(str_repeat("\x01", 300))]],
        ];
    }

    /**
     * @param array<string, mixed> $members
     */
    #[DataProvider('ecEntryThatOpensslCannotLoadProvider')]
    public function testAuthenticateRefetchesJwksWhenOpensslCannotLoadEcKeyForToken(array $members): void
    {
        // The cached JWKS has one EC entry with the `kid` and the `alg` of
        // the token. The JWT library makes a PEM text from the entry, but
        // does not load it. OpenSSL cannot load that text. In the first two
        // rows, the point is not on the curve that the entry declares. Thus
        // the JWKS has no key for the token. The JWKS of the refetch has
        // the good key.
        $jwksSequence = [
            ['keys' => [self::jwk('ec', $members)]],
            ['keys' => [self::jwk('ec')]],
        ];

        $result = $this->authenticateJwtWithJwksSequence(self::signedJwt('ES256'), $jwksSequence);

        $this->assertTrue($result['authenticated']);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function rsaKeyThatOpensslCannotUseProvider(): array
    {
        // OpenSSL has limits for an RSA public key. The public exponent
        // must be smaller than the modulus. The modulus has a maximum of
        // 16384 bits. For a modulus above 3072 bits, the public exponent
        // has a maximum of 64 bits.
        return [
            'public exponent of 2048 bytes' => ['rsa', ['e' => self::b64u("\xff" . str_repeat("\x55", 2047))]],
            'modulus of 16392 bits' => ['rsa', ['n' => self::b64u("\x80" . str_repeat("\x55", 2048))]],
            'modulus of 4096 bits, public exponent of 72 bits' => [
                'rsa4096',
                ['e' => self::b64u("\x80" . str_repeat("\x00", 7) . "\x01")],
            ],
        ];
    }

    /**
     * @param string $name A key of {@see RSA_KEYS}.
     * @param array<string, mixed> $members
     */
    #[DataProvider('rsaKeyThatOpensslCannotUseProvider')]
    public function testAuthenticateRefetchesJwksWhenOpensslCannotUseRsaKeyForToken(string $name, array $members): void
    {
        // The cached JWKS has one RSA entry with the `kid` and the `alg` of
        // the token. The JWT library imports the entry, but OpenSSL cannot
        // do a public key operation with the key. Thus the JWKS has no key
        // for the token. The JWKS of the refetch has the good key.
        $jwksSequence = [
            ['keys' => [self::jwk($name, ['kid' => 'kid_shared'] + $members)]],
            ['keys' => [self::jwk('rsa', ['kid' => 'kid_shared'])]],
        ];

        $result = $this->authenticateJwtWithJwksSequence(self::signedJwt('RS256', 'kid_shared'), $jwksSequence);

        $this->assertTrue($result['authenticated']);
        // The first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthenticateGivesNoRsaKeyThatOpensslCannotUseToPssPackage(): void
    {
        if (class_exists(\phpseclib3\Crypt\RSA::class)) {
            $this->markTestSkipped('The phpseclib package is present.');
        }
        // For its RSASSA-PSS algorithm, the JWT library gives the key to
        // the phpseclib package. The classes of this file take the place of
        // that package. They record each key that the library gives to
        // them, and they verify no signature. The classes must not go into
        // other tests.
        require __DIR__ . '/Fixtures/session_pss_package.php';

        // Releases of the JWT library before 7.1.0 do not have the
        // algorithm. They give no key to the package.
        $calls = isset(JWT::$supported_algs['PS256']) ? 1 : 0;
        $input = self::signingInput('PS256', 'kid_rsa');
        $jwt = $input . '.' . self::b64u(str_repeat("\x01", 256));

        // The library gives a usual RSA key to the package.
        $jwks = ['keys' => [self::jwk('rsa', ['alg' => 'PS256'])]];
        $this->assertInvalidJwt($this->authenticateJwt($jwt, $jwks, 3));
        $this->assertCount($calls, \phpseclib3\Crypt\PublicKeyLoader::$keys);

        // The package can do its calculation with no limit for the size of
        // the public exponent. With this exponent, the calculation can use
        // many seconds. OpenSSL cannot use the key, so the SDK must not
        // give it to the library.
        $exponent = self::b64u("\xff" . str_repeat("\x55", 2047));
        $jwks = ['keys' => [self::jwk('rsa', ['alg' => 'PS256', 'e' => $exponent])]];
        $this->assertInvalidJwt($this->authenticateJwt($jwt, $jwks, 3));
        $this->assertCount($calls, \phpseclib3\Crypt\PublicKeyLoader::$keys);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthenticateAcceptsRs256TokenWhenOpensslRefusesRsaEncryptionWithNoPadding(): void
    {
        // In FIPS mode, the OpenSSL of some Linux distributions permits RSA
        // encryption only with OAEP padding. It refuses RSA encryption with
        // no padding for each key, and it still verifies an RSA signature.
        // For the SDK code, the function of this file takes the place of
        // the PHP function and refuses the same operations. The function
        // must not go into other tests.
        require __DIR__ . '/Fixtures/session_openssl_no_padding.php';

        $result = $this->authenticateJwt(self::signedJwt('RS256'), ['keys' => [self::jwk('rsa')]], 3);

        $this->assertTrue($result['authenticated']);
        // The RSA entry is a key, so the SDK does not refetch the JWKS.
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function textKeyWithLineBreakProvider(): array
    {
        return [
            'a line of other text before the key' => ["junk\n", ''],
            'many line breaks before the key' => [str_repeat("\n", 65536), ''],
            'a line break after the key' => ['', "\n"],
        ];
    }

    #[DataProvider('textKeyWithLineBreakProvider')]
    public function testAuthenticateRejectsTokenWhenTextOfItsKeyHasLineBreak(string $before, string $after): void
    {
        // The JWT library keeps the `x` member of an OKP entry as text. It
        // divides that text at each line break and uses the last line that
        // is not empty as the key. Thus the library verifies the token with
        // each of these entries. For a text with millions of line breaks,
        // the library uses more memory than PHP permits. A base64url value
        // has no line break, so such an entry is not a key.
        $jwk = self::okpJwk();
        $jwk['x'] = $before . $jwk['x'] . $after;
        $input = self::signingInput('EdDSA', 'kid_okp');
        $signature = sodium_crypto_sign_detached($input, sodium_crypto_sign_secretkey(self::ed25519KeyPair()));

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [$jwk]], 3);

        $this->assertInvalidJwt($result);
        // The JWKS has no key for the token: the first request, then one
        // refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function importedEntryThatCannotVerifyProvider(): array
    {
        return [
            'RS256 token, P-256 key with alg RS256' => ['RS256', 'ec'],
            'RS256 token, RSA key of a different key pair' => ['RS256', 'rsa3072'],
            'RS256 token, RSA key below 2048 bits' => ['RS256', 'rsa1024'],
            'ES256 token, RSA key with alg ES256' => ['ES256', 'rsa'],
            'ES256 token, secp256k1 key with alg ES256' => ['ES256', 'k256'],
        ];
    }

    #[DataProvider('importedEntryThatCannotVerifyProvider')]
    public function testAuthenticateDoesNotRefetchJwksWhenLibraryImportsEntryForToken(string $alg, string $name): void
    {
        // This test records a limit that stays. The cached JWKS has one
        // entry with the `kid` and the `alg` of the token. The JWT library
        // imports the entry, and OpenSSL can use the key, but the key
        // cannot verify the token. In some rows, the key has a type that
        // the algorithm cannot use. In the last row, the key is on a
        // different curve that has the size of the curve of the algorithm.
        // The library has no classification of key types or curves by
        // algorithm, and the session verifier has no list of algorithm
        // names. Thus the SDK cannot find such an entry before the
        // verification. The token is not valid, and the SDK does not
        // refetch the JWKS. The JWKS of a refetch has the good key.
        $members = ['kid' => 'kid_shared', 'alg' => $alg];
        $jwksSequence = [
            ['keys' => [self::jwk($name, $members)]],
            ['keys' => [self::jwk($alg === 'RS256' ? 'rsa' : 'ec', $members)]],
        ];

        $result = $this->authenticateJwtWithJwksSequence(self::signedJwt($alg, 'kid_shared'), $jwksSequence);

        $this->assertInvalidJwt($result);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function keyFileProvider(): array
    {
        return [
            'RS256 token, file with the RSA public key' => ['RS256', 'rsa'],
            'ES256 token, file with the P-256 public key' => ['ES256', 'ec'],
            'ES256 token of the P-384 key, file with the P-384 public key' => ['ES256', 'p384'],
        ];
    }

    #[DataProvider('keyFileProvider')]
    public function testAuthenticateDoesNotReadKeyFromFileThatJwksEntryNames(string $alg, string $name): void
    {
        // The JWT library keeps the `x` member of an OKP entry as text. If
        // the entry declares an algorithm of the OpenSSL family, the
        // library gives that text to OpenSSL. The OpenSSL functions of PHP
        // read a text that starts with `file://` as the path of a key
        // file. Here the file has the public key of the key pair that
        // signed the token.
        //
        // In the first two rows, the token verifies if PHP reads the file.
        // In the last row, the hash of the algorithm does not have the
        // size of the curve. The SDK does its curve size check on each key
        // that OpenSSL loads. Thus that check also stops the token of the
        // last row, and only the first two rows show the PEM rule.
        //
        // The library changes the characters `-` and `_` of the `x` member
        // and adds `=` characters to a length that is a multiple of 4. Thus
        // the path is relative, and the `x` member has 16 characters.
        $input = self::signingInput($alg, 'kid_file');
        $signature = $name === 'rsa' ? self::rsaSignature($input) : self::ecdsaSignature($input, $name);
        $entry = [
            'kty' => 'OKP',
            'kid' => 'kid_file',
            'alg' => $alg,
            'use' => 'sig',
            'crv' => 'Ed25519',
            'x' => 'file://./key.pem',
        ];

        $directory = sys_get_temp_dir() . '/workos_session_' . bin2hex(random_bytes(8));
        mkdir($directory);
        file_put_contents($directory . '/key.pem', openssl_pkey_get_details(self::signingKey($name))['key']);
        $workingDirectory = getcwd();
        chdir($directory);
        try {
            $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [$entry]], 3);
        } finally {
            chdir($workingDirectory);
            unlink($directory . '/key.pem');
            rmdir($directory);
        }

        $this->assertInvalidJwt($result);
        // The entry is not a key of its algorithm. Thus the JWKS has no key
        // for the token: the first request, then one refetch.
        $this->assertCount(2, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function malformedHeaderProvider(): array
    {
        return [
            'alg is a list' => [['alg' => ['RS256']]],
            'alg is a number' => [['alg' => 256]],
            'alg is null' => [['alg' => null]],
            'kid is a number' => [['kid' => 7]],
            'kid is a list' => [['kid' => ['kid_rsa']]],
            'kid is empty' => [['kid' => '']],
            'kid is null' => [['kid' => null]],
        ];
    }

    /**
     * @param array<string, mixed> $header
     */
    #[DataProvider('malformedHeaderProvider')]
    public function testAuthenticateRejectsHeaderMemberOfWrongType(array $header): void
    {
        // The signature is good. Only the header member can stop the token.
        $claims = ['sid' => 'session_test', 'auth_time' => time(), 'exp' => time() + 3600];
        $input = self::b64u(json_encode($header + ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'kid_rsa']))
            . '.' . self::b64u(json_encode($claims));
        $jwt = $input . '.' . self::b64u(self::rsaSignature($input));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk('rsa')]]);

        $this->assertInvalidJwt($result);
        // The header check stops the token before the SDK requests the JWKS.
        $this->assertCount(0, $this->requestHistory);
    }

    public function testAuthenticateRejectsTokenWithEmptySignature(): void
    {
        $jwt = self::signingInput('RS256', 'kid_rsa') . '.';

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk('rsa')]]);

        $this->assertInvalidJwt($result);
        // The SDK stops the token before it requests the JWKS.
        $this->assertCount(0, $this->requestHistory);
    }

    public function testAuthenticateAcceptsEcKeyWithMovedCoordinateBoundary(): void
    {
        // This test records a gap of the JWT library that stays open. The
        // 64 bytes of x and y are those of the good point. Only the
        // boundary between x and y is in a different position: x has 33
        // bytes and y has 31 bytes. RFC 7518 sections 6.2.1.2 and 6.2.1.3
        // require the full size of a coordinate for x and for y. The JWT
        // library joins x and y, so it imports the good point. Only the
        // owner of the private key of a published key can make such a
        // token. If this test fails, the library has a new check: change
        // the expectation to a rejection.
        $good = self::jwk('ec');
        $x = base64_decode(strtr($good['x'], '-_', '+/'));
        $y = base64_decode(strtr($good['y'], '-_', '+/'));
        $moved = self::jwk('ec', ['x' => self::b64u($x . $y[0]), 'y' => self::b64u(substr($y, 1))]);

        $result = $this->authenticateJwt(self::signedJwt('ES256'), ['keys' => [$moved]]);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformedRsaEntryThatLibraryImportsProvider(): array
    {
        return [
            'n has a line break in the middle' => ['n_line_break'],
            'n has a space at the end' => ['n_space'],
            'n has a character that is not a base64url character' => ['n_other_character'],
            'e has a = character at the end' => ['e_padding'],
        ];
    }

    #[DataProvider('malformedRsaEntryThatLibraryImportsProvider')]
    public function testAuthenticateAcceptsMalformedRsaEntryThatLibraryImports(string $defect): void
    {
        // This test records a gap of the JWT library that stays open. Each
        // entry has the n and e values of the good key, with one defect. A
        // base64url value has no line break, no space, no padding and no
        // other character (RFC 7515 section 2). The library decodes n and
        // e with no strict check. It ignores each character that is not a
        // base64 character, and it ignores padding that the value does not
        // need. Thus the library imports the good key from each entry. Only
        // the owner of the private key of a published key can make such a
        // token. If this test fails, the library has a new check: change
        // the expectation to a rejection.
        $good = self::jwk('rsa');
        $n = $good['n'];
        $malformed = match ($defect) {
            'n_line_break' => self::jwk('rsa', ['n' => substr($n, 0, 100) . "\n" . substr($n, 100)]),
            'n_space' => self::jwk('rsa', ['n' => $n . ' ']),
            'n_other_character' => self::jwk('rsa', ['n' => substr($n, 0, 100) . '!' . substr($n, 100)]),
            'e_padding' => self::jwk('rsa', ['e' => $good['e'] . '=']),
        };

        $result = $this->authenticateJwt(self::signedJwt('RS256'), ['keys' => [$malformed]]);

        $this->assertTrue($result['authenticated']);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidEs384SignatureProvider(): array
    {
        return [
            'one bit changed' => ['tampered'],
            '95 bytes' => ['short'],
            '97 bytes, zero byte at the end' => ['long'],
            '98 bytes, zero byte before r and before s' => ['zero_prefixed'],
            'the signature two times' => ['twice'],
            'DER form' => ['der'],
            'r and s are zero' => ['zero'],
        ];
    }

    #[DataProvider('invalidEs384SignatureProvider')]
    public function testAuthenticateRejectsInvalidEs384Signature(string $defect): void
    {
        $input = self::signingInput('ES384', 'kid_p384');
        $good = self::ecdsaSignature($input, 'p384', hash: OPENSSL_ALGO_SHA384);
        $signature = match ($defect) {
            'tampered' => substr($good, 0, 60) . chr(ord($good[60]) ^ 0x01) . substr($good, 61),
            'short' => substr($good, 0, 95),
            'long' => $good . "\x00",
            'zero_prefixed' => "\x00" . substr($good, 0, 48) . "\x00" . substr($good, 48),
            'twice' => $good . $good,
            'der' => self::ecdsaSignature($input, 'p384', der: true, hash: OPENSSL_ALGO_SHA384),
            'zero' => str_repeat("\x00", 96),
        };

        $result = $this->authenticateJwt($input . '.' . self::b64u($signature), ['keys' => [self::jwk('p384')]], 3);

        $this->assertInvalidJwt($result);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * Fixed keys and tokens. In each signature, r and s start with a zero
     * byte. One signature in 65536 has this form, so a test cannot make one
     * in a short time. The tokens expire in the year 2100.
     */
    private const ZERO_BYTE_SIGNATURES = [
        'ES256' => [
            'jwk' => [
                'kty' => 'EC',
                'kid' => 'kid_fixed_es256',
                'alg' => 'ES256',
                'use' => 'sig',
                'crv' => 'P-256',
                'x' => 'keyG_JLaSlgd3CWsNIk3H0O09ynQiScEmuJgtJ11BCo',
                'y' => 'zj18ppgL7Ut1qwL1vGRxT1CCNedF2uMG5wGQgIn_TXU',
            ],
            'token' => 'eyJhbGciOiJFUzI1NiIsInR5cCI6IkpXVCIsImtpZCI6ImtpZF9maXhlZF9lczI1NiJ9'
                . '.eyJzaWQiOiJzZXNzaW9uX3Rlc3QiLCJhdXRoX3RpbWUiOjE3MDAwMDAwMDAsImV4cCI6NDEwMjQ0NDgwMH0'
                . '.AKY2dYi4hVuXPy97XyXXTMLew5u3V3pr40CR3qupgbUAuE4a4xbQaNp_PoC62nduSGfmojWxSLHnxLgG4U-o5g',
        ],
        'ES384' => [
            'jwk' => [
                'kty' => 'EC',
                'kid' => 'kid_fixed_es384',
                'alg' => 'ES384',
                'use' => 'sig',
                'crv' => 'P-384',
                'x' => '7rTZ-ZlnCTlbBwBCMnDeNmQIKb0dNatFpyzMfUXfEFEGp7Bo5AigmwyOe_BwO9H6',
                'y' => 'uSmBKkISYuMAq8O16934mw-DA8e0rrfPGHMjtnIK8v8MN8Og0UeghSsMQ2kf50_I',
            ],
            'token' => 'eyJhbGciOiJFUzM4NCIsInR5cCI6IkpXVCIsImtpZCI6ImtpZF9maXhlZF9lczM4NCJ9'
                . '.eyJzaWQiOiJzZXNzaW9uX3Rlc3QiLCJhdXRoX3RpbWUiOjE3MDAwMDAwMDAsImV4cCI6NDEwMjQ0NDgwMH0'
                . '.ALoTHhB5uaza0EY1Guup9dV9OqyohoxA5SY_tbniFXuzWAi0jGZ6vE3SHJw5SP3t'
                . 'AAR1EMK3X7PLLw3PUk1yse6-d3AVNPq8bfmZC93OxtG2tQbA6Td8YwH38BUp0RRb',
        ],
    ];

    /**
     * @return array<string, array{0: string}>
     */
    public static function zeroByteSignatureProvider(): array
    {
        return [
            'ES256, 62 bytes' => ['ES256'],
            'ES384, 94 bytes' => ['ES384'],
        ];
    }

    #[DataProvider('zeroByteSignatureProvider')]
    public function testAuthenticateRejectsEcdsaSignatureWithoutZeroBytesAtStartOfRAndS(string $alg): void
    {
        ['jwk' => $jwk, 'token' => $token] = self::ZERO_BYTE_SIGNATURES[$alg];

        // The full form of the signature is good.
        $this->assertTrue($this->authenticateJwt($token, ['keys' => [$jwk]])['authenticated']);

        // The JWT library removes the zero bytes at the start of r and s.
        // Thus it also verifies the signature when these two bytes are
        // absent. That form is too short for the JWS form r || s.
        [$header, $payload, $signature] = explode('.', $token);
        $signature = base64_decode(strtr($signature, '-_', '+/'));
        $half = intdiv(strlen($signature), 2);
        $this->assertSame("\x00", $signature[0]);
        $this->assertSame("\x00", $signature[$half]);
        $short = substr($signature, 1, $half - 1) . substr($signature, $half + 1);

        $result = $this->authenticateJwt($header . '.' . $payload . '.' . self::b64u($short), ['keys' => [$jwk]]);

        $this->assertInvalidJwt($result);
        $this->assertCount(1, $this->requestHistory);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function futureTimeClaimsProvider(): array
    {
        // The JWT library does not compare the iat claim with its clock when
        // the token has an nbf claim. For the comparison, the library
        // changes the largest integer of PHP to a floating-point number. A
        // claim that is equal to that number is not too large.
        return [
            'nbf in the future' => [['nbf' => 4102444800]],
            'iat in the future' => [['iat' => 4102444800]],
            'nbf and iat in the future' => [['nbf' => 4102444800, 'iat' => 4102444800]],
            'nbf of 9.0e18' => [['nbf' => 9.0e18]],
            'nbf of 5 and iat of 1.0e19' => [['nbf' => 5, 'iat' => 1.0e19]],
            'iat of the largest integer as a floating-point number' => [['iat' => (float) PHP_INT_MAX]],
        ];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('futureTimeClaimsProvider')]
    public function testAuthenticateDoesNotCompareNbfAndIatWithClock(array $claims): void
    {
        // The JWT library compares nbf and iat with its clock. The SDK never
        // had this comparison, so a time in the future must not stop the
        // token. Two other checks of the library stay: refer to the two
        // tests that follow.
        [$jwks, $jwt] = $this->buildSignedJwt($claims + ['sid' => 'session_test', 'exp' => time() + 3600]);

        $result = $this->authenticateJwt($jwt, $jwks);

        $this->assertTrue($result['authenticated']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function nonNumericTimeClaimsProvider(): array
    {
        return [
            'iat is a string' => [['iat' => 'yesterday']],
            'iat is true' => [['iat' => true]],
            'iat is false' => [['iat' => false]],
            'iat is a string, nbf of 5' => [['nbf' => 5, 'iat' => 'yesterday']],
            'iat is true, nbf of 5' => [['nbf' => 5, 'iat' => true]],
            'nbf is a list' => [['nbf' => [1]]],
            'nbf is an empty string' => [['nbf' => '']],
        ];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('nonNumericTimeClaimsProvider')]
    public function testAuthenticateRejectsIatOrNbfThatIsNotANumber(array $claims): void
    {
        // This test records a check of the JWT library that the SDK cannot
        // stop. The library rejects a token whose iat or nbf claim is not a
        // number. It does this check of the iat claim for each token, with
        // or with no nbf claim.
        [$jwks, $jwt] = $this->buildSignedJwt($claims + ['sid' => 'session_test', 'exp' => time() + 3600]);

        $result = $this->authenticateJwt($jwt, $jwks);

        $this->assertInvalidJwt($result);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function timeClaimsAboveLargestIntegerProvider(): array
    {
        return [
            'iat of 1.0e19' => [['iat' => 1.0e19]],
            'nbf of 1.0e19' => [['nbf' => 1.0e19]],
            'nbf of 9.3e18' => [['nbf' => 9.3e18]],
            'nbf is the string 1e19' => [['nbf' => '1e19']],
        ];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('timeClaimsAboveLargestIntegerProvider')]
    public function testAuthenticateRejectsIatOrNbfAboveLargestInteger(array $claims): void
    {
        // This test records a check of the JWT library that the SDK cannot
        // stop. The library rejects a token whose nbf claim has a value
        // larger than the largest integer of PHP. It does the same for the
        // iat claim when the token has no nbf claim.
        [$jwks, $jwt] = $this->buildSignedJwt($claims + ['sid' => 'session_test', 'exp' => time() + 3600]);

        $result = $this->authenticateJwt($jwt, $jwks);

        $this->assertInvalidJwt($result);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public static function nulMemberNameProvider(): array
    {
        return [
            'header member' => [["\0a" => 1], []],
            'claim' => [[], ["\0a" => 1]],
        ];
    }

    /**
     * @param array<string, mixed> $header
     * @param array<string, mixed> $claims
     */
    #[DataProvider('nulMemberNameProvider')]
    public function testAuthenticateRejectsMemberNameThatStartsWithNul(array $header, array $claims): void
    {
        // This test records a limit of the JWT library that the SDK cannot
        // stop. The library decodes JSON to PHP objects, and a PHP object
        // cannot have a property whose name starts with U+0000.
        $claims += ['sid' => 'session_test', 'auth_time' => time(), 'exp' => time() + 3600];
        $input = self::b64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'kid_rsa'] + $header))
            . '.' . self::b64u(json_encode($claims));
        $jwt = $input . '.' . self::b64u(self::rsaSignature($input));

        $result = $this->authenticateJwt($jwt, ['keys' => [self::jwk('rsa')]]);

        $this->assertInvalidJwt($result);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function libraryOutcomeProvider(): array
    {
        return [
            'the library verifies the token' => ['good'],
            'the library throws for the signature' => ['bad_signature'],
            'the library throws for the key' => ['bad_key'],
            'the library raises a PHP warning' => ['warning'],
        ];
    }

    /**
     * A token and a JWKS for one result of the JWT library.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: bool} JWT, JWKS, expected result.
     */
    private static function tokenForLibraryOutcome(string $outcome): array
    {
        return match ($outcome) {
            'good' => [self::signedJwt('RS256'), ['keys' => [self::jwk('rsa')]], true],
            'bad_signature' => [
                self::signingInput('RS256', 'kid_rsa') . '.' . self::b64u(str_repeat("\x01", 256)),
                ['keys' => [self::jwk('rsa')]],
                false,
            ],
            'bad_key' => [self::signedJwt('RS256'), ['keys' => [self::jwk('rsa', ['n' => []])]], false],
            // For a signature of zero bytes, the library reads a string
            // offset that does not exist.
            'warning' => [
                self::signingInput('ES256', 'kid_ec') . '.' . self::b64u(str_repeat("\x00", 64)),
                ['keys' => [self::jwk('ec')]],
                false,
            ],
        };
    }

    #[DataProvider('libraryOutcomeProvider')]
    public function testAuthenticateRestoresClockAndLeewayOfJwtLibrary(string $outcome): void
    {
        [$jwt, $jwks, $authenticated] = self::tokenForLibraryOutcome($outcome);

        // An application can set these static properties for its own
        // tokens. The session check changes them for the time of the
        // library call, and must put them back in each condition.
        JWT::$leeway = 600;
        JWT::$timestamp = 1234567890;
        try {
            // Three responses are available, because the SDK refetches the
            // JWKS one time when the library cannot import the key.
            $result = $this->authenticateJwt($jwt, $jwks, 3);
            $leeway = JWT::$leeway;
            $timestamp = JWT::$timestamp;
        } finally {
            JWT::$leeway = 0;
            JWT::$timestamp = null;
        }

        $this->assertSame($authenticated, $result['authenticated']);
        $this->assertSame(600, $leeway);
        $this->assertSame(1234567890, $timestamp);
    }

    #[DataProvider('libraryOutcomeProvider')]
    public function testAuthenticateRestoresErrorHandlerOfApplication(string $outcome): void
    {
        [$jwt, $jwks, $authenticated] = self::tokenForLibraryOutcome($outcome);
        $sealed = SessionManager::sealSessionFromAuthResponse(
            accessToken: $jwt,
            refreshToken: 'ref_test',
            cookiePassword: $this->cookiePassword,
        );
        // Three responses are available, because the SDK refetches the JWKS
        // one time when the library cannot import the key.
        $client = $this->createMockClient(array_fill(0, 3, ['status' => 200, 'body' => $jwks]));

        // The session check sets its own error handler for the time of the
        // library call. After the check, the handler of the application
        // must be the current handler again.
        $handler = static fn (): bool => true;
        set_error_handler($handler);
        try {
            $result = $client->sessionManager()->authenticate(
                sessionData: $sealed,
                cookiePassword: $this->cookiePassword,
                clientId: 'client_123',
            );
            // set_error_handler() returns the current handler.
            $current = set_error_handler(null);
            restore_error_handler();
        } finally {
            restore_error_handler();
        }

        $this->assertSame($authenticated, $result['authenticated']);
        $this->assertSame($handler, $current);
    }

    public function testAuthenticateGivesNoPhpWarningOfJwtLibraryToStandardErrorHandler(): void
    {
        // The error handler of the session check must stop a PHP warning
        // of the JWT library. If it does not, the standard error handler
        // of PHP gets the warning. That handler can write the warning to
        // the log or to the page. It also records the warning as the last
        // error.
        [$jwt, $jwks] = self::tokenForLibraryOutcome('warning');

        error_clear_last();
        $result = $this->authenticateJwt($jwt, $jwks);

        $this->assertInvalidJwt($result);
        $this->assertNull(error_get_last());
    }

    public function testAuthenticateRejectsTokenWhenAlgorithmTableOfJwtLibraryHasOtherForm(): void
    {
        // A later release of the JWT library can change the form of its
        // algorithm table. PHP then raises an error that is not an
        // exception when the SDK reads the table. The application must get
        // the usual failure and not that error.
        $table = JWT::$supported_algs;
        JWT::$supported_algs['RS256'] = (object) ['function' => 'openssl', 'algorithm' => 'SHA256'];
        try {
            $result = $this->authenticateJwt(self::signedJwt('RS256'), ['keys' => [self::jwk('rsa')]]);
        } finally {
            JWT::$supported_algs = $table;
        }

        $this->assertInvalidJwt($result);
        $this->assertCount(0, $this->requestHistory);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAuthenticateIsIndependentOfClockAndLeewayOfJwtLibrary(): void
    {
        // An application can set the static clock and leeway of the JWT
        // library for its own tokens. The session check must not use them
        // and must not change them.
        $farFuture = time() + 10 * 365 * 86400;
        JWT::$timestamp = $farFuture;
        JWT::$leeway = 600;

        // With the clock of the application, this token is expired.
        [$jwks, $jwt] = $this->buildSignedJwt(['sid' => 'session_test', 'exp' => time() + 3600]);
        $this->assertTrue($this->authenticateJwt($jwt, $jwks)['authenticated']);

        // With the leeway of the application, this token is not expired.
        [$jwks, $jwt] = $this->buildSignedJwt(['sid' => 'session_test', 'exp' => time() - 60]);
        JWT::$timestamp = null;
        $this->assertInvalidJwt($this->authenticateJwt($jwt, $jwks));

        // The clock of the application is 1 second after the epoch. With
        // that clock, the iat claim of this token is a time in the future.
        JWT::$timestamp = 1;
        [$jwks, $jwt] = $this->buildSignedJwt(['sid' => 'session_test', 'iat' => time(), 'exp' => time() + 3600]);
        $this->assertTrue($this->authenticateJwt($jwt, $jwks)['authenticated']);

        // With the clock of the application at the smallest integer, each
        // iat claim is in the future.
        JWT::$timestamp = PHP_INT_MIN;
        $this->assertTrue($this->authenticateJwt($jwt, $jwks)['authenticated']);

        $this->assertSame(PHP_INT_MIN, JWT::$timestamp);
        $this->assertSame(600, JWT::$leeway);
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
