<?php

declare(strict_types=1);

// @oagen-ignore-file

namespace WorkOS;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use WorkOS\Exception\ApiException;
use WorkOS\Exception\AuthenticationException;
use WorkOS\Exception\AuthorizationException;
use WorkOS\Exception\BadRequestException;
use WorkOS\Exception\BaseRequestException;
use WorkOS\Exception\ConfigurationException;
use WorkOS\Exception\ConflictException;
use WorkOS\Exception\ConnectionException;
use WorkOS\Exception\NotFoundException;
use WorkOS\Exception\RateLimitExceededException;
use WorkOS\Exception\ServerException;
use WorkOS\Exception\TimeoutException;
use WorkOS\Exception\UnprocessableEntityException;
use WorkOS\Internal\Utf8;
use WorkOS\WorkloadIdentity\CredentialsMiddleware;
use WorkOS\WorkloadIdentity\RecoveryState;

class HttpClient
{
    /**
     * The retry count a client gets when none is passed: the default of
     * `maxRetries` on {@see WorkOS::__construct()}, which is generated and so
     * cannot be referenced. The workload identity token exchange uses it too.
     *
     * @internal
     */
    public const DEFAULT_MAX_RETRIES = 3;

    private const RETRY_STATUS_CODES = [429, 500, 502, 503, 504];

    /**
     * The longest wait, in seconds, that a `Retry-After` header can cause
     * before one retry. A larger value from a server or a proxy does not
     * block the process for longer. workos-node and workos-python use the
     * same limit.
     */
    private const MAX_RETRY_AFTER_SECONDS = 60;

    private Client $client;

    /**
     * The API key as credentials. Empty for a client built by
     * {@see WorkloadIdentity\Client::create()}, whose handler stack
     * authenticates each attempt instead.
     */
    private readonly Credentials $credentials;

    /**
     * True for a client built by {@see WorkloadIdentity\Client::create()}: it
     * authenticates with workload identity and has no API key.
     */
    private readonly bool $workloadIdentity;

    public function __construct(
        private readonly string $apiKey,
        private readonly ?string $clientId,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly int $maxRetries,
        ?\GuzzleHttp\HandlerStack $handler = null,
        private readonly ?string $userAgent = null,
    ) {
        $this->client = new Client([
            'handler' => $handler,
        ]);
        $this->credentials = new StaticKeyCredentials($apiKey);
        $this->workloadIdentity = $handler !== null && CredentialsMiddleware::isInstalledOn($handler);
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey !== '' ? $this->apiKey : null;
    }

    /**
     * The API key, for a request that sends it as the client secret: the
     * sign-in calls, the SSO token exchange and the session refresh. It has
     * no other caller, which is why the message for a workload identity
     * client can say what the request does with the key.
     *
     * @throws ConfigurationException when the client has no API key. Nothing has been sent at that point.
     */
    public function requireApiKey(): string
    {
        $apiKey = $this->getApiKey();
        if ($apiKey === null) {
            throw new ConfigurationException(
                $this->workloadIdentity
                    ? 'This method needs an API key: this request sends it as the client secret. A client that authenticates with workload identity has no API key, so use a client built with one for this call.'
                    : 'This operation requires a WorkOS API key. Provide apiKey when instantiating WorkOS or via WORKOS_API_KEY.',
            );
        }

        return $apiKey;
    }

    public function getClientId(): ?string
    {
        return $this->clientId;
    }

    public function requireClientId(): string
    {
        if ($this->clientId === null || $this->clientId === '') {
            throw new ConfigurationException(
                'This operation requires a WorkOS client ID. Provide clientId when instantiating WorkOS or via WORKOS_CLIENT_ID.',
            );
        }

        return $this->clientId;
    }

    /**
     * Build a fully-qualified URL without making an HTTP request.
     *
     * Used for redirect endpoints (e.g., SSO authorize, logout) where the
     * caller needs a URL to redirect the user's browser to.
     *
     * @param array<string, mixed> $query
     */
    public function buildUrl(string $path, array $query = [], ?RequestOptions $options = null): string
    {
        $url = $this->resolveUrl($path, $options);
        $queryString = http_build_query($query);
        if ($queryString !== '') {
            $url .= '?' . $queryString;
        }

        return $url;
    }

    public function request(
        string $method,
        string $path,
        ?array $query = null,
        ?array $body = null,
        ?RequestOptions $options = null,
    ): ?array {
        $maxRetries = $this->resolveMaxRetries($options);
        // Keyed once, before the first attempt, so every retry of a POST
        // carries the key the server may already have seen.
        $idempotencyKey = $this->resolveIdempotencyKey($method, $options);
        // One per logical request, shared by every attempt, so a transport
        // retry does not grant the credentials middleware a second 401 recovery.
        $recovery = new RecoveryState();

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                $response = $this->client->request(
                    $method,
                    $this->resolveUrl($path, $options),
                    $this->buildRequestOptions($method, $query, $body, $options, $idempotencyKey, $recovery),
                );
            } catch (NetworkExceptionInterface|ResponseTimeoutException $e) {
                // Covers ConnectException on Guzzle 7 and 8, plus what Guzzle 8 split out of it:
                // NetworkException (e.g. a timeout before response headers, cURL 52/56) and
                // ResponseTimeoutException (a timeout after response headers).
                if ($attempt < $maxRetries) {
                    $this->sleep($attempt);
                    continue;
                }

                throw $this->mapTransportException($e);
            } catch (RequestException $e) {
                $response = null;
                if ($e instanceof ResponseException) {
                    $response = $e->getResponse();
                } elseif (method_exists($e, 'getResponse')) {
                    // BC layer for guzzle 7
                    $response = $e->getResponse();
                }

                if ($response instanceof ResponseInterface) {
                    $statusCode = $response->getStatusCode();
                    if (in_array($statusCode, self::RETRY_STATUS_CODES, true) && $attempt < $maxRetries) {
                        $this->sleep($attempt, $response->getHeaderLine('Retry-After'));
                        continue;
                    }

                    throw $this->mapApiException($response, $e);
                }

                if ($attempt < $maxRetries) {
                    $this->sleep($attempt);
                    continue;
                }

                throw $this->mapTransportException($e);
            }

            $statusCode = $response->getStatusCode();
            if (in_array($statusCode, self::RETRY_STATUS_CODES, true) && $attempt < $maxRetries) {
                $this->sleep($attempt, $response->getHeaderLine('Retry-After'));
                continue;
            }

            if ($statusCode >= 400) {
                throw $this->mapApiException($response);
            }

            return $this->decodeResponse($response);
        }

        throw new ConnectionException('Request failed after exhausting retries.');
    }

    public function requestPage(
        string $method,
        string $path,
        ?array $query = null,
        ?array $body = null,
        ?string $modelClass = null,
        ?RequestOptions $options = null,
    ): PaginatedResponse {
        $response = $this->request($method, $path, $query, $body, $options) ?? [];

        return PaginatedResponse::fromArray(
            $response,
            $modelClass,
            function (array $cursorParams) use ($method, $path, $query, $body, $modelClass, $options): PaginatedResponse {
                unset($query['before'], $query['after']);
                $nextQuery = array_filter(
                    array_merge($query ?? [], $cursorParams),
                    fn ($value) => $value !== null,
                );

                return $this->requestPage(
                    $method,
                    $path,
                    $nextQuery,
                    $body,
                    $modelClass,
                    $options,
                );
            },
        );
    }

    private function buildRequestOptions(
        string $method,
        ?array $query,
        ?array $body,
        ?RequestOptions $options,
        ?string $idempotencyKey,
        RecoveryState $recovery,
    ): array {
        $headers = [
            'Content-Type' => 'application/json',
        ];

        // Resolved on every attempt. A static key resolves to the same header
        // each time; an empty key resolves to none.
        $headers = array_merge($headers, $this->credentials->resolve()->headers);

        if ($options?->extraHeaders !== null) {
            $headers = array_merge($headers, $options->extraHeaders);
        }

        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        // Always set User-Agent last so callers cannot override it via extraHeaders.
        $headers['User-Agent'] = $this->userAgent ?? sprintf('%s/%s', Version::SDK_IDENTIFIER, Version::SDK_VERSION);

        $requestOptions = [
            'headers' => $headers,
            'http_errors' => false,
            'timeout' => $this->resolveTimeout($options),
            RecoveryState::REQUEST_OPTION => $recovery,
        ];

        if ($query !== null) {
            $requestOptions['query'] = $query;
        }

        if ($body !== null) {
            // An empty array serializes to the JSON array `[]`, but JSON-object
            // endpoints expect an object `{}`. This happens whenever a body is
            // entirely optional and every field is omitted (e.g. challengeFactor
            // on a TOTP factor). Cast to an object so the empty case encodes as
            // `{}`; non-empty associative arrays already encode as objects.
            $requestOptions['json'] = $body === [] ? (object) $body : $body;
        }

        return $requestOptions;
    }

    private function resolveUrl(string $path, ?RequestOptions $options): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        $baseUrl = $options !== null && $options->baseUrl !== null ? $options->baseUrl : $this->baseUrl;
        $baseUrl = rtrim($baseUrl, '/');
        return $baseUrl . '/' . self::encodePathSegments(ltrim($path, '/'));
    }

    /**
     * RFC 3986 path-segment encoding for an entire path string.
     *
     * Splits `$path` on `/`, percent-encodes any unsafe characters in each
     * segment, and reassembles with `/` separators. Existing valid
     * percent-encoded triplets (`%XX`) are preserved verbatim, so generated
     * services that already call `rawurlencode($id)` are not double-encoded.
     *
     * Defense-in-depth: when a service forgets to encode an interpolated ID
     * like `om_xyz?foo`, non-slash unsafe characters (`?`, `#`, etc.) inside
     * the segment are percent-encoded instead of opening a new query or
     * fragment. A raw `/` inside an unencoded ID still acts as a path
     * separator — callers are responsible for `rawurlencode`-ing IDs that can
     * contain `/`.
     */
    private static function encodePathSegments(string $path): string
    {
        if ($path === '') {
            return '';
        }
        $segments = explode('/', $path);
        return implode('/', array_map([self::class, 'encodePathSegment'], $segments));
    }

    private static function encodePathSegment(string $segment): string
    {
        if ($segment === '') {
            return '';
        }
        // Re-encode each character except RFC 3986 pchar safe characters and
        // already-formed `%XX` triplets. Keeps idempotency for callers that
        // already rawurlencoded their input.
        return preg_replace_callback(
            '/%[0-9A-Fa-f]{2}|[^A-Za-z0-9\-._~!$&\'()*+,;=:@]/',
            static function (array $match): string {
                $value = $match[0];
                // Preserve existing percent-encoded triplets.
                if (strlen($value) === 3 && $value[0] === '%') {
                    return $value;
                }
                return rawurlencode($value);
            },
            $segment,
        ) ?? $segment;
    }

    private function resolveTimeout(?RequestOptions $options): int
    {
        return $options !== null && $options->timeout !== null ? $options->timeout : $this->timeout;
    }

    private function resolveMaxRetries(?RequestOptions $options): int
    {
        return $options !== null && $options->maxRetries !== null ? $options->maxRetries : $this->maxRetries;
    }

    private function decodeResponse(ResponseInterface $response): ?array
    {
        if ($response->getStatusCode() === 204) {
            return null;
        }

        $contents = $response->getBody()->getContents();
        if ($contents === '') {
            return null;
        }

        $decoded = json_decode($contents, true);
        if (!is_array($decoded)) {
            $statusCode = $response->getStatusCode();
            $requestId = $response->getHeaderLine('X-Request-ID') ?: null;
            $preview = Utf8::truncate($contents, 200);

            throw new Exception\ApiException(
                sprintf('Expected JSON response but received non-JSON body (HTTP %d): %s', $statusCode, $preview),
                $statusCode,
                $requestId,
            );
        }

        return $decoded;
    }

    /**
     * Map a 4xx/5xx HTTP response to the corresponding {@see ApiException} subclass.
     *
     * The full decoded JSON body (if any) is threaded through to the exception's
     * `$rawBody` property so callers can read fields the SDK doesn't surface as
     * dedicated properties (e.g. `pending_authentication_token` from headless AuthKit).
     *
     * @param ResponseInterface $response The error response.
     * @param \Throwable|null   $previous Underlying transport exception, if any.
     */
    private function mapApiException(ResponseInterface $response, ?\Throwable $previous = null): ApiException
    {
        $statusCode = $response->getStatusCode();
        $requestId = $response->getHeaderLine('X-Request-ID') ?: null;
        $body = $this->decodeErrorBody($response);
        $rawBody = $body['rawBody'];

        return match ($statusCode) {
            400 => new BadRequestException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            401 => new AuthenticationException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            403 => new AuthorizationException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            404 => new NotFoundException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            409 => new ConflictException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            422 => new UnprocessableEntityException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            429 => new RateLimitExceededException(
                $body['message'],
                $statusCode,
                $requestId,
                $previous,
                $body['code'],
                $body['error'],
                $rawBody,
                self::parseRetryAfter($response->getHeaderLine('Retry-After')),
            ),
            500, 502, 503, 504 => new ServerException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
            default => new BaseRequestException($body['message'], $statusCode, $requestId, $previous, $body['code'], $body['error'], $rawBody),
        };
    }

    /**
     * Parse an error response body into the fields used to build an {@see ApiException}.
     *
     * Falls back to a synthetic message when the body is empty, and treats the
     * raw contents as the message when the body isn't valid JSON. The decoded
     * body itself (when JSON-shaped) is always returned in `rawBody` for callers
     * that need to read additional response fields.
     *
     * @return array{message: string, code: ?string, error: ?string, rawBody: ?array<string, mixed>}
     */
    private function decodeErrorBody(ResponseInterface $response): array
    {
        $contents = (string) $response->getBody();
        if ($contents === '') {
            return [
                'message' => sprintf('WorkOS request failed with status %d.', $response->getStatusCode()),
                'code' => null,
                'error' => null,
                'rawBody' => null,
            ];
        }

        $decoded = json_decode($contents, true);
        if (is_array($decoded)) {
            $message = $decoded['message'] ?? $decoded['error_description'] ?? $decoded['error'] ?? null;
            if (is_string($message) && $message !== '') {
                $code = isset($decoded['code']) && is_string($decoded['code']) ? $decoded['code'] : null;
                $error = isset($decoded['error']) && is_string($decoded['error']) ? $decoded['error'] : null;
                return ['message' => $message, 'code' => $code, 'error' => $error, 'rawBody' => $decoded];
            }

            return ['message' => $contents, 'code' => null, 'error' => null, 'rawBody' => $decoded];
        }

        return ['message' => $contents, 'code' => null, 'error' => null, 'rawBody' => null];
    }

    private function mapTransportException(\Throwable $exception): \Exception
    {
        if ($this->isTimeoutException($exception)) {
            return new TimeoutException(sprintf('Request timed out: %s', $exception->getMessage()), 0, $exception);
        }

        return new ConnectionException(sprintf('Connection failed: %s', $exception->getMessage()), 0, $exception);
    }

    private function isTimeoutException(\Throwable $exception): bool
    {
        if ($exception instanceof NetworkTimeoutException || $exception instanceof ResponseTimeoutException) {
            return true;
        }

        if ($exception instanceof ConnectException || $exception instanceof RequestException) {
            if ($exception instanceof ConnectTimeoutException) {
                return true;
            }

            if (method_exists($exception, 'getHandlerContext')) {
                // BC layer for guzzle 7
                $errno = $exception->getHandlerContext()['errno'] ?? null;
                if ($errno === 28) {
                    return true;
                }
            }
        }

        return str_contains(strtolower($exception->getMessage()), 'timed out');
    }

    private static function parseRetryAfter(?string $retryAfter): ?int
    {
        if ($retryAfter === null || trim($retryAfter) === '') {
            return null;
        }

        if (is_numeric($retryAfter)) {
            return max(0, (int) $retryAfter);
        }

        $timestamp = strtotime($retryAfter);
        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - time());
    }

    /**
     * The caller's key when supplied, through `idempotencyKey` or an
     * `Idempotency-Key` extra header; otherwise a new key for POST requests.
     */
    private function resolveIdempotencyKey(string $method, ?RequestOptions $options): ?string
    {
        if ($options?->idempotencyKey !== null) {
            return $options->idempotencyKey;
        }

        foreach (array_keys($options->extraHeaders ?? []) as $name) {
            if (strcasecmp((string) $name, 'Idempotency-Key') === 0) {
                return null;
            }
        }

        if (strtoupper($method) !== 'POST') {
            return null;
        }

        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private function sleep(int $attempt, ?string $retryAfter = null): void
    {
        usleep(self::retryDelayMicroseconds($attempt, $retryAfter));
    }

    /**
     * How long to wait after failed attempt `$attempt` (zero-based): the
     * server's `Retry-After` when it sent one, to a maximum of
     * {@see self::MAX_RETRY_AFTER_SECONDS}, otherwise exponential backoff
     * with jitter.
     *
     * @internal Shared with the workload identity token exchange.
     */
    public static function retryDelayMicroseconds(int $attempt, ?string $retryAfter = null): int
    {
        $retryAfterSeconds = self::parseRetryAfter($retryAfter);
        if ($retryAfterSeconds !== null) {
            // The limit applies to the seconds: a very large value does not
            // fit in an int after the conversion to microseconds.
            return min($retryAfterSeconds, self::MAX_RETRY_AFTER_SECONDS) * 1000000;
        }

        $delay = min((2 ** $attempt) * 1000, 30000);
        $jitter = random_int(0, (int) ($delay * 0.1));

        return ($delay + $jitter) * 1000;
    }
}
