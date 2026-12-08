<?php

declare(strict_types=1);
// @oagen-ignore-file
// This file is hand-maintained. It has the helpers that keep one sealed
// session in more than one cookie. The generator cannot make this
// client-side logic from the OpenAPI spec.

namespace WorkOS;

/**
 * Helpers that keep one sealed session in more than one cookie.
 *
 * A browser does not store a cookie that is larger than 4096 bytes. A
 * sealed session with a large access token (for example a token with many
 * claims) can be larger. The SDK does not read or write HTTP cookies: the
 * application does that. These helpers tell the application which cookies
 * to write, to read and to delete:
 *
 * - {@see splitSessionCookie()} gives the cookies to write and the stale
 *   cookie names to delete.
 * - {@see joinSessionCookie()} gives the sealed session from the cookies
 *   of a request.
 * - {@see sessionCookieNames()} gives each cookie name of the session, for
 *   a logout.
 *
 * The methods are static. They need no client, no API key and no network.
 *
 * ## The cookies of one session
 *
 * The head cookie has the name that the application selects (`$name`). If
 * the sealed session fits in one cookie, the head cookie holds it. Thus a
 * small session has the same cookie as before. If the sealed session does
 * not fit, the head cookie holds the marker `chunks-N-T`. The chunk cookies
 * `{$name}_0` to `{$name}_{N-1}` then hold the parts of the sealed session.
 * N is the number of chunk cookies. T is the first 16 hexadecimal
 * characters of the SHA-256 digest of the sealed session.
 * {@see joinSessionCookie()} gives a value only if the chunk cookies agree
 * with T. T is not a signature. Only the methods of {@see SessionManager}
 * verify a session.
 *
 * ## What the helpers do not do
 *
 * - They do not seal, unseal or verify a session. Use {@see SessionManager}
 *   for that.
 * - They do not read or write a cookie, and they set no cookie attributes.
 *   Write each cookie of the session with the same attributes (Path,
 *   Domain, Secure, HttpOnly, SameSite and lifetime). Delete a stale cookie
 *   with the same Path and Domain. If the cookie name starts with
 *   `__Host-` or `__Secure-`, also set the Secure attribute in the
 *   deletion. Without that attribute, the browser ignores the deletion.
 * - They do not make the session smaller. The browser sends all cookies of
 *   the session in one `Cookie` header, and the server sends them in
 *   `Set-Cookie` headers. A server or a proxy has limits for the size of
 *   these headers. A server refuses a request above its limit before the
 *   application runs. The application then cannot delete the cookies. For
 *   this reason, the application must give `$maxTotalSize`.
 *
 * ## How to find `$maxTotalSize`
 *
 * `$maxTotalSize` is the smaller of these two numbers:
 *
 * 1. The request limit. This is the limit of the server and of each proxy
 *    for a request header. Subtract the size of the other request headers
 *    and cookies that the limit includes. If the limit is for the full
 *    header line, also subtract 10 bytes. These are the 8 bytes of
 *    `Cookie: ` and the 2 bytes of the line end. If the request has other
 *    cookies, also subtract 2 bytes for the separator `; `.
 * 2. The response limit. This is the limit of the server and of each proxy
 *    for the response headers. Subtract the other response headers, and
 *    subtract 174 bytes for each cookie of the session. The 174 bytes are
 *    the text `Set-Cookie: `, the line end, and 160 bytes for the
 *    attributes. Each stale cookie that the application deletes adds one
 *    more `Set-Cookie` line. The cookies of the request control the count
 *    of the stale names.
 *
 * Take each limit from the configuration and the documentation of the
 * server version. Example for nginx 1.31.3 with PHP-FPM 8.5.9:
 *
 * - The directive `large_client_header_buffers` has the default `4 8k`.
 *   nginx answers with status 400 if one request header line is larger
 *   than one buffer. Thus the line `Cookie: ...` can have 8190 bytes
 *   before its line end.
 * - The directive `fastcgi_buffer_size` has the default of one memory
 *   page. The nginx documentation gives 4k or 8k for it. nginx answers with
 *   status 502 if the response headers of PHP-FPM do not fit in this
 *   buffer. Make sure that the response headers of a session in chunks fit
 *   in this buffer.
 *
 * The size that the helpers count is an upper limit. It counts 3 bytes for
 * each byte that a cookie writer can percent-encode. `setcookie()`
 * percent-encodes the `+`, `/` and `=` of a sealed session, and
 * `setrawcookie()` does not. Do not increase `$maxTotalSize` because of
 * this difference.
 *
 * ## Rules for the application
 *
 * - Delete each cookie of `stale_names` in the same response that writes
 *   `cookies`. There are two reasons. The first reason is the size.
 *   `$maxTotalSize` is a limit only for the cookies that
 *   {@see splitSessionCookie()} gives. If stale chunk cookies stay in the
 *   browser, the subsequent `Cookie` header can be larger than the limit of
 *   the server. The second reason is the earlier session. If the new
 *   session fits in one cookie, the stale chunk cookies are a full copy of
 *   the earlier session. If the browser later has a head cookie with the
 *   marker of that session, {@see joinSessionCookie()} gives the earlier
 *   session.
 * - If {@see splitSessionCookie()} throws, write no session cookie. The
 *   browser then keeps the cookies of the earlier session, and
 *   {@see joinSessionCookie()} gives that session on the subsequent
 *   request. Make a decision: delete the session cookies and make the user
 *   sign in again, or keep the earlier session. After a new sign-in, do
 *   not keep the earlier session. It can be the session of a different
 *   user. Delete each cookie that {@see sessionCookieNames()} gives.
 * - The attributes of one cookie must fit in 160 bytes. If they are larger,
 *   decrease `$maxCookieSize` by the difference.
 * - Write and read the cookies with the cookie functions of one framework.
 *   The read then decodes the same form that the write encodes.
 *   {@see joinSessionCookie()} needs the decoded values, which `$_COOKIE`
 *   holds.
 * - Do not let a framework encrypt these cookies, for example with the
 *   `EncryptCookies` middleware of Laravel. The encrypted cookie is larger
 *   than the size that the helpers count.
 * - Do not use other cookies with the names `{$name}_0`, `{$name}_1` and so
 *   on.
 *
 * Two responses to requests that the browser sent at the same time can
 * leave cookies of two sessions in the browser. {@see joinSessionCookie()}
 * then gives one full session or null. It does not put parts of two
 * sessions together. If the result is null, the user must sign in again.
 *
 * If the browser has two sets of session cookies with different Path or
 * Domain attributes, a request can have two cookies of one name. `$_COOKIE`
 * then holds only the first cookie of that name, as it does for a session
 * in one cookie. Thus {@see joinSessionCookie()} reads the first cookie of
 * each name.
 *
 * ## Deployment sequence
 *
 * An application with more than one instance must obey this sequence:
 *
 * 1. Deploy a version that reads the session with
 *    {@see joinSessionCookie()} and that still writes one cookie. When this
 *    version writes or deletes the session cookie, it also deletes each
 *    other name that {@see sessionCookieNames()} gives.
 * 2. When each instance runs that version, deploy the version that writes
 *    with {@see splitSessionCookie()}.
 *
 * An instance of an older version cannot read a session in chunks. It gives
 * the marker to the unseal method, and that method throws.
 *
 * Rollback hazard: a version that does not delete the chunk cookies writes
 * the head cookie and leaves them in the browser. The `Cookie` header can
 * then be larger than the limit of the server. Roll back only to the
 * version of step 1.
 */
final class SessionCookie
{
    /**
     * Default of `$maxCookieSize`: 4096 bytes minus 160 bytes for the
     * attributes of one cookie.
     */
    public const DEFAULT_MAX_COOKIE_SIZE = 3936;

    private const MAX_CHUNKS = 999;

    private const MARKER_PREFIX = 'chunks-';

    private const TAG_LENGTH = 16;

    private const DIGITS = '0123456789';

    private const TAG_BYTES = '0123456789abcdef';

    private const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /**
     * Bytes that a cookie writer does not percent-encode. Each one has the
     * weight 1. Each other byte has the weight 3.
     */
    private const LIGHT_BYTES = self::LETTERS . self::DIGITS . '-_.';

    /**
     * Bytes of a valid cookie name: the cookie-name characters of RFC 6265
     * without `$`, `%` and `.`.
     */
    private const NAME_BYTES = self::LETTERS . self::DIGITS . "!#&'*+-^_`|~";

    /**
     * Bytes of a valid cookie value (RFC 6265): 0x21, 0x23 to 0x2B, 0x2D to
     * 0x3A, 0x3C to 0x5B and 0x5D to 0x7E.
     */
    private const VALUE_BYTES = '!'
        . "#$%&'()*+"
        . '-./' . self::DIGITS . ':'
        . '<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ['
        . ']^_`abcdefghijklmnopqrstuvwxyz{|}~';

    /**
     * Give the cookies to write for a sealed session, and the stale cookie
     * names to delete.
     *
     * If the session fits in one cookie, `cookies` has one cookie with the
     * name `$name` and the value `$value`. If not, `cookies` has the chunk
     * cookies `{$name}_0`, `{$name}_1` and so on, and then the head cookie
     * `$name` with the marker. Write each cookie of `cookies`. Delete each
     * name of `stale_names` in the same response.
     *
     * The size of a cookie is the size of its name, 1 for the `=`, and the
     * size of its value. A byte that is an ASCII letter, an ASCII digit,
     * `-`, `_` or `.` counts as 1. Each other byte counts as 3, which is the
     * size of its percent-encoded form.
     *
     * ```php
     * $sealed = SessionManager::sealSessionFromAuthResponse($accessToken, $refreshToken, $cookiePassword, $user);
     * $options = ['expires' => time() + 1209600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'];
     * try {
     *     $result = SessionCookie::splitSessionCookie('wos-session', $sealed, $_COOKIE, $maxTotalSize);
     * } catch (\InvalidArgumentException $error) {
     *     // The session is too large. Write no session cookie. This is a
     *     // new sign-in, so delete each cookie of the earlier session.
     *     $result = ['cookies' => [], 'stale_names' => SessionCookie::sessionCookieNames('wos-session', $_COOKIE)];
     * }
     * foreach ($result['stale_names'] as $staleName) {
     *     setcookie($staleName, '', ['expires' => 1] + $options);
     * }
     * foreach ($result['cookies'] as $cookieName => $cookieValue) {
     *     setcookie($cookieName, $cookieValue, $options);
     * }
     * ```
     *
     * @param string $name The cookie name of the session. It must not be empty. Each character must be an
     *   ASCII letter, an ASCII digit or one of ``!#&'*+-^_`|~``. A `.` is not valid, because PHP changes it
     *   to `_` in the keys of `$_COOKIE`. A name that has only ASCII digits, or `-` and then only ASCII
     *   digits (for example `7`, `007` or `-5`), is not valid. PHP changes an array key such as `7` or
     *   `-5` to an integer.
     * @param string $value The sealed session that a seal method of {@see SessionManager} gives. It must not
     *   be empty. Each character must be a cookie-value character of RFC 6265: printable ASCII with no
     *   space, `"`, `,`, `;` or `\`. The value must not have the form of a marker.
     * @param array<array-key, mixed> $existingNames The cookie names of the current request: `$_COOKIE`
     *   itself, or a list of names. If one or more keys of the array are strings, the keys are the names.
     *   If not, the values are the names. The method ignores an element that is not a string.
     * @param int $maxTotalSize The largest size that all cookies of the session can have together. The
     *   total size is the sum of the cookie sizes, plus 2 for each cookie after the first one (the `; `
     *   in a `Cookie` header). The class description tells how to find this number.
     * @param int $maxCookieSize The largest size of one cookie. The default is 4096 minus 160 bytes for
     *   the attributes of the cookie. The method uses a larger number as it is, but a browser does not
     *   store a cookie that is larger than 4096 bytes.
     * @return array{cookies: array<string, string>, stale_names: list<string>} `cookies` has the cookie
     *   value for each cookie name to write. The head cookie is the last one. `stale_names` has each
     *   session cookie name of `$existingNames` that is not in `cookies`.
     * @throws \InvalidArgumentException If `$name` or `$value` is not valid, or if `$maxCookieSize` is
     *   too small. Also if the value needs more than 999 chunk cookies, or if the total size is larger
     *   than `$maxTotalSize`. The method then gives no cookie to write.
     */
    public static function splitSessionCookie(
        #[\SensitiveParameter]
        string $name,
        #[\SensitiveParameter]
        string $value,
        #[\SensitiveParameter]
        array $existingNames,
        // A call with the arguments in the wrong sequence can give a text in
        // the position of a size. Thus the sizes have the attribute too.
        #[\SensitiveParameter]
        int $maxTotalSize,
        #[\SensitiveParameter]
        int $maxCookieSize = self::DEFAULT_MAX_COOKIE_SIZE,
    ): array {
        self::assertName($name);
        self::assertValue($value);

        $nameWeight = self::weight($name);
        $cookies = [];
        if ($nameWeight + 1 + self::weight($value) <= $maxCookieSize) {
            $cookies[$name] = $value;
        } else {
            $length = strlen($value);
            $position = 0;
            for ($index = 0; $position < $length; $index++) {
                if ($index >= self::MAX_CHUNKS) {
                    throw new \InvalidArgumentException(
                        'The value needs more than ' . self::MAX_CHUNKS . ' chunk cookies.'
                    );
                }
                $chunkName = $name . '_' . $index;
                // The name and the `=` use a part of the cookie size.
                $used = self::weight($chunkName) + 1;
                $end = $maxCookieSize > $used
                    ? self::chunkEnd($value, $position, $maxCookieSize - $used)
                    : $position;
                if ($end === $position) {
                    throw new \InvalidArgumentException('$maxCookieSize is too small for one chunk cookie.');
                }
                $cookies[$chunkName] = substr($value, $position, $end - $position);
                $position = $end;
            }
            $marker = self::MARKER_PREFIX . count($cookies) . '-' . self::tag($value);
            if ($nameWeight + 1 + self::weight($marker) > $maxCookieSize) {
                throw new \InvalidArgumentException('$maxCookieSize is too small for the head cookie.');
            }
            $cookies[$name] = $marker;
        }

        // Between two cookies, a `Cookie` header has the 2 bytes `; `.
        $totalSize = 2 * (count($cookies) - 1);
        foreach ($cookies as $cookieName => $cookieValue) {
            $totalSize += self::weight($cookieName) + 1 + self::weight($cookieValue);
        }
        if ($totalSize > $maxTotalSize) {
            throw new \InvalidArgumentException(
                "The session cookies have a total size of {$totalSize}. This is larger than \$maxTotalSize."
            );
        }

        return [
            'cookies' => $cookies,
            'stale_names' => self::sessionNames($name, $existingNames, $cookies),
        ];
    }

    /**
     * Give the sealed session from the cookies of a request.
     *
     * The method reads the head cookie `$name`. If its value is a marker,
     * the method reads exactly the chunk cookies that the marker names and
     * puts their values together. The result is null if the head cookie is
     * absent or empty. The result is also null if a chunk cookie is absent
     * or empty, or if the chunk cookies do not agree with the marker. A
     * cookie value that is not a string is an absent cookie.
     *
     * The cookies come from the browser. The method does not throw for their
     * content, and it does not verify the session. Give the result to
     * {@see SessionManager::authenticate()}. That method unseals the session
     * and verifies the access token: its signature and its expiration.
     * {@see SessionManager::unsealData()} only decrypts the session. It does
     * not examine the access token.
     *
     * ```php
     * $sealed = SessionCookie::joinSessionCookie('wos-session', $_COOKIE);
     * if ($sealed !== null) {
     *     $result = $workos->sessionManager()->authenticate($sealed, $cookiePassword, $clientId);
     * }
     * ```
     *
     * @param string $name The cookie name of the session. {@see splitSessionCookie()} gives the rules for
     *   a valid name.
     * @param array<array-key, mixed> $cookies The cookies of the current request, with decoded values:
     *   `$_COOKIE`, or the array that a framework gives (Symfony HttpFoundation:
     *   `$request->cookies->all()`).
     * @return string|null The sealed session, or null if the cookies hold no full session.
     * @throws \InvalidArgumentException If `$name` is not valid.
     */
    public static function joinSessionCookie(
        #[\SensitiveParameter]
        string $name,
        #[\SensitiveParameter]
        array $cookies,
    ): ?string {
        self::assertName($name);

        $head = self::cookieValue($cookies, $name);
        if ($head === null) {
            return null;
        }
        $marker = self::parseMarker($head);
        if ($marker === null) {
            return $head;
        }

        [$count, $tag] = $marker;
        $value = '';
        for ($index = 0; $index < $count; $index++) {
            $chunk = self::cookieValue($cookies, $name . '_' . $index);
            if ($chunk === null) {
                return null;
            }
            $value .= $chunk;
        }
        // The tag is the digest of the UTF-8 form of the value. Bytes that
        // are not valid UTF-8 have no such form. The expression is empty and
        // constant: it only tells if the bytes are valid UTF-8.
        if (preg_match('//u', $value) !== 1) {
            return null;
        }

        return hash_equals(self::tag($value), $tag) ? $value : null;
    }

    /**
     * Give each cookie name of the session in the current request, for a
     * logout.
     *
     * A session cookie name is `$name`, or `$name`, then `_`, then one or
     * more ASCII digits. The result has each such name of `$existingNames`
     * one time, in the sequence of its first occurrence. This includes the
     * chunk cookies of an earlier session that are stale.
     *
     * ```php
     * foreach (SessionCookie::sessionCookieNames('wos-session', $_COOKIE) as $cookieName) {
     *     setcookie($cookieName, '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true]);
     * }
     * ```
     *
     * @param string $name The cookie name of the session. {@see splitSessionCookie()} gives the rules for
     *   a valid name.
     * @param array<array-key, mixed> $existingNames The cookie names of the current request: `$_COOKIE`
     *   itself, or a list of names. If one or more keys of the array are strings, the keys are the names.
     *   If not, the values are the names. The method ignores an element that is not a string.
     * @return list<string> The names of the cookies to delete.
     * @throws \InvalidArgumentException If `$name` is not valid.
     */
    public static function sessionCookieNames(
        #[\SensitiveParameter]
        string $name,
        #[\SensitiveParameter]
        array $existingNames,
    ): array {
        self::assertName($name);

        return self::sessionNames($name, $existingNames, []);
    }

    /**
     * Throw if `$name` is not a valid name for the head cookie.
     *
     * The message does not show `$name`. A call with the arguments in the
     * wrong sequence can give a sealed session as `$name`.
     */
    private static function assertName(#[\SensitiveParameter] string $name): void
    {
        $length = strlen($name);
        if ($length === 0 || strspn($name, self::NAME_BYTES) !== $length) {
            throw new \InvalidArgumentException(
                'The cookie name is empty, or it has a character that is not valid.'
            );
        }
        // PHP changes an array key such as "7" or "-5" to an integer. A name
        // of that form is thus not safe as a key of the cookie array.
        $digits = $name[0] === '-' ? $length - 1 : $length;
        if ($digits > 0 && strspn($name, self::DIGITS, $length - $digits) === $digits) {
            throw new \InvalidArgumentException('The cookie name must not be a number.');
        }
    }

    /**
     * Throw if `$value` is not a valid value for {@see splitSessionCookie()}.
     */
    private static function assertValue(#[\SensitiveParameter] string $value): void
    {
        $length = strlen($value);
        if ($length === 0 || strspn($value, self::VALUE_BYTES) !== $length) {
            throw new \InvalidArgumentException(
                'The value is empty, or it has a character that is not valid in a cookie value.'
            );
        }
        if (self::parseMarker($value) !== null) {
            throw new \InvalidArgumentException('The value must not have the form of a chunk marker.');
        }
    }

    /**
     * Give the weight of `$text`: 1 for each byte of {@see LIGHT_BYTES} and
     * 3 for each other byte. This is the largest size that the text can have
     * after a cookie writer percent-encodes it.
     */
    private static function weight(#[\SensitiveParameter] string $text): int
    {
        $length = strlen($text);
        $light = 0;
        for ($offset = 0; $offset < $length; $offset++) {
            $run = strspn($text, self::LIGHT_BYTES, $offset);
            $light += $run;
            // The byte after the run is not light. The loop skips it.
            $offset += $run;
        }

        return 3 * $length - 2 * $light;
    }

    /**
     * Give the end of the longest part of `$value` from `$position` whose
     * weight is not larger than `$capacity`.
     */
    private static function chunkEnd(#[\SensitiveParameter] string $value, int $position, int $capacity): int
    {
        $length = strlen($value);
        $end = $position;
        while ($end < $length && $capacity > 0) {
            $light = strspn($value, self::LIGHT_BYTES, $end, $capacity);
            if ($light > 0) {
                $end += $light;
                $capacity -= $light;
                continue;
            }
            if ($capacity < 3) {
                break;
            }
            $end++;
            $capacity -= 3;
        }

        return $end;
    }

    /**
     * Give the tag of `$value`: the first 16 hexadecimal characters of its
     * SHA-256 digest.
     */
    private static function tag(#[\SensitiveParameter] string $value): string
    {
        return substr(hash('sha256', $value), 0, self::TAG_LENGTH);
    }

    /**
     * Give the chunk count and the tag of the marker `chunks-N-T`. The
     * result is null if `$text` is not a marker.
     *
     * The test is exact. N has 1 to 3 ASCII digits, and its first digit is
     * not `0`. T has exactly 16 characters of `0` to `9` and `a` to `f`.
     *
     * @return array{int, string}|null
     */
    private static function parseMarker(#[\SensitiveParameter] string $text): ?array
    {
        $prefixLength = strlen(self::MARKER_PREFIX);
        $digits = strlen($text) - $prefixLength - 1 - self::TAG_LENGTH;
        if ($digits < 1 || $digits > 3 || !str_starts_with($text, self::MARKER_PREFIX)) {
            return null;
        }
        $tagStart = $prefixLength + $digits + 1;
        if (
            $text[$prefixLength] === '0'
            || strspn($text, self::DIGITS, $prefixLength, $digits) !== $digits
            || $text[$tagStart - 1] !== '-'
            || strspn($text, self::TAG_BYTES, $tagStart) !== self::TAG_LENGTH
        ) {
            return null;
        }

        return [(int) substr($text, $prefixLength, $digits), substr($text, $tagStart)];
    }

    /**
     * Give the value of the cookie `$cookieName`. The result is null if the
     * cookie is absent, if its value is not a string, or if its value is
     * the empty string.
     *
     * @param array<array-key, mixed> $cookies
     */
    private static function cookieValue(
        #[\SensitiveParameter]
        array $cookies,
        #[\SensitiveParameter]
        string $cookieName,
    ): ?string {
        $value = $cookies[$cookieName] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Give the session cookie names of `$name` in `$existingNames` that are
     * not keys of `$written`. Each name occurs one time, in the sequence of
     * its first occurrence.
     *
     * A session cookie name is `$name`, or `$name`, then `_`, then one or
     * more ASCII digits. The comparison is exact and uses byte operations.
     *
     * @param array<array-key, mixed> $existingNames
     * @param array<string, mixed> $written
     * @return list<string>
     */
    private static function sessionNames(
        #[\SensitiveParameter]
        string $name,
        #[\SensitiveParameter]
        array $existingNames,
        #[\SensitiveParameter]
        array $written,
    ): array {
        // If one or more keys are strings, the array is a cookie array and
        // its keys are the names. If not, the array is a list of names.
        $keysAreNames = false;
        foreach ($existingNames as $key => $unused) {
            if (is_string($key)) {
                $keysAreNames = true;
                break;
            }
        }
        $candidates = $keysAreNames ? array_keys($existingNames) : $existingNames;

        $prefix = $name . '_';
        $prefixLength = strlen($prefix);
        $names = [];
        foreach ($candidates as $candidate) {
            // An integer is never a session cookie name.
            if (!is_string($candidate)) {
                continue;
            }
            if ($candidate !== $name) {
                $digits = strlen($candidate) - $prefixLength;
                if (
                    $digits < 1
                    || !str_starts_with($candidate, $prefix)
                    || strspn($candidate, self::DIGITS, $prefixLength) !== $digits
                ) {
                    continue;
                }
            }
            if (isset($written[$candidate])) {
                continue;
            }
            $written[$candidate] = true;
            $names[] = $candidate;
        }

        return $names;
    }
}
