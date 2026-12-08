<?php

declare(strict_types=1);
// @oagen-ignore-file
// Hand-maintained tests for the SessionCookie helpers.

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use WorkOS\SessionCookie;
use WorkOS\SessionManager;

/**
 * The file `SessionCookie/cases.json` holds a table of cases. One case has:
 *
 * - `fn`: `split`, `join`, `names` or `scenario`;
 * - `in` (or `scenario`): the arguments;
 * - `expect`: the result, or `error`: the method must throw;
 * - `requires` (optional): what the platform must be able to do.
 *
 * A text in a case is a JSON string, or an object `{repeat, bytes, offset}`.
 * Such an object is a text of `bytes` characters. Character i is
 * `repeat[(offset + i) mod length(repeat)]`.
 *
 * The tests give each `existing_names` value and each `cookies` value to the
 * method as the array that `json_decode` made. Thus a JSON object member
 * with a name such as `"7"` has an integer key, as it has in `$_COOKIE`.
 */
class SessionCookieTest extends TestCase
{
    private const SEED = 0x5EED5;

    private const INPUT_COUNT = 1500;

    private const NO_LIMIT = 1000000;

    private const NAME_CHARACTERS = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!#&'*+-^_`|~";

    private const VALUE_CHARACTERS = '!#$%&\'()*+-./0123456789:<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[]^_`abcdefghijklmnopqrstuvwxyz{|}~';

    private const VALUE_ALPHABETS = [
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_',
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/',
        self::VALUE_CHARACTERS,
        '!#$%&\'()*+/:<=>?@[]^`{|}~',
    ];

    /** Values that are almost a marker. Each one is a plain value. */
    private const ALMOST_MARKERS = [
        'chunks-3',
        'chunks-0-0123456789abcdef',
        'chunks-01-0123456789abcdef',
        'chunks-1000-0123456789abcdef',
        'chunks-3-0123456789ABCDEF',
        'chunks-3-0123456789abcde',
        'Chunks-3-0123456789abcdef',
        'chunks-3-0123456789abcdef0',
    ];

    /** A fixed expression for a marker. The tests do not make it from a cookie name. */
    private const MARKER_PATTERN = '/\Achunks-([1-9][0-9]{0,2})-([0-9a-f]{16})\z/';

    // -- The table of cases --

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('splitCases')]
    public function testSplitCase(array $case): void
    {
        $this->skipUnlessPlatformPermits($case);
        $in = $case['in'];
        $value = self::textOrOther($in['value']);

        if (isset($case['error'])) {
            $this->assertSame('invalid_argument', $case['error']);
            $wrongType = !is_string($in['name'])
                || !is_string($value)
                || !is_array($in['existing_names'])
                || !is_int($in['max_total_size'])
                || (array_key_exists('max_cookie_size', $in) && !is_int($in['max_cookie_size']));
            $this->assertInvalidArgument(static fn () => self::split($in, $value), $wrongType);

            return;
        }

        $result = self::split($in, $value);
        $this->assertSame(['cookies', 'stale_names'], array_keys($result));
        $this->assertSame(self::expectedPairs($case['expect']['cookies']), self::pairs($result['cookies']));
        $this->assertSame($case['expect']['stale_names'], $result['stale_names']);
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('joinCases')]
    public function testJoinCase(array $case): void
    {
        $this->skipUnlessPlatformPermits($case);
        $name = $case['in']['name'];
        $cookies = self::cookieArray($case['in']['cookies']);

        if (isset($case['error'])) {
            $this->assertSame('invalid_argument', $case['error']);
            $wrongType = !is_string($name) || !is_array($cookies);
            $this->assertInvalidArgument(
                static fn () => SessionCookie::joinSessionCookie($name, $cookies),
                $wrongType,
            );

            return;
        }

        $expected = $case['expect'] === null ? null : self::text($case['expect']);
        $this->assertSame($expected, SessionCookie::joinSessionCookie($name, $cookies));
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('namesCases')]
    public function testNamesCase(array $case): void
    {
        $this->skipUnlessPlatformPermits($case);
        $name = $case['in']['name'];
        $existingNames = $case['in']['existing_names'];

        if (isset($case['error'])) {
            $this->assertSame('invalid_argument', $case['error']);
            $wrongType = !is_string($name) || !is_array($existingNames);
            $this->assertInvalidArgument(
                static fn () => SessionCookie::sessionCookieNames($name, $existingNames),
                $wrongType,
            );

            return;
        }

        $this->assertSame($case['expect'], SessionCookie::sessionCookieNames($name, $existingNames));
    }

    /**
     * One scenario uses the three methods in sequence, as an application
     * does. It runs two times: with a list of names as `$existingNames`,
     * and with the cookie array itself.
     *
     * @param array<string, mixed> $case
     */
    #[DataProvider('scenarioCases')]
    public function testScenarioCase(array $case): void
    {
        $this->skipUnlessPlatformPermits($case);
        $scenario = $case['scenario'];
        $expect = $case['expect'];
        $name = $scenario['name'];
        $value = self::text($scenario['value']);
        $startJar = [];
        foreach ($scenario['jar'] as [$cookieName, $cookieValue]) {
            $this->assertArrayNotHasKey($cookieName, $startJar);
            $startJar[$cookieName] = self::text($cookieValue);
        }
        $expectedJoin = self::text($expect['join']);
        $this->assertSame($value, $expectedJoin);

        foreach (['list of names', 'cookie array'] as $form) {
            $namesOf = static fn (array $jar): array => $form === 'cookie array' ? $jar : array_keys($jar);

            // Step 1: the read path before the write.
            $joinBefore = $expect['join_before'] === null ? null : self::text($expect['join_before']);
            $this->assertSame($joinBefore, SessionCookie::joinSessionCookie($name, $startJar), $form);

            // Step 2: the write path.
            $arguments = [$name, $value, $namesOf($startJar), $scenario['max_total_size']];
            if (array_key_exists('max_cookie_size', $scenario)) {
                $arguments[] = $scenario['max_cookie_size'];
            }
            $result = SessionCookie::splitSessionCookie(...$arguments);
            $this->assertSame(self::expectedPairs($expect['cookies']), self::pairs($result['cookies']), $form);
            $this->assertSame($expect['stale_names'], $result['stale_names'], $form);

            // Step 3: the application does not delete the stale names.
            $jarWithoutDelete = array_replace($startJar, $result['cookies']);
            $this->assertSameMapping(self::textMapping($expect['jar_without_delete']), $jarWithoutDelete);
            $this->assertSame($expectedJoin, SessionCookie::joinSessionCookie($name, $jarWithoutDelete), $form);

            // Step 4: the application deletes the stale names.
            $jarWithDelete = array_replace(
                array_diff_key($startJar, array_flip($result['stale_names'])),
                $result['cookies'],
            );
            $this->assertSameMapping(self::textMapping($expect['jar_with_delete']), $jarWithDelete);
            $this->assertSame($expectedJoin, SessionCookie::joinSessionCookie($name, $jarWithDelete), $form);

            // Step 5: the names of the session are the names that split gave.
            $this->assertEqualsCanonicalizing(
                array_keys($result['cookies']),
                SessionCookie::sessionCookieNames($name, $namesOf($jarWithDelete)),
                $form,
            );

            // Step 6: the logout.
            foreach ([$jarWithoutDelete, $jarWithDelete] as $jar) {
                $names = SessionCookie::sessionCookieNames($name, $namesOf($jar));
                $afterLogout = array_diff_key($jar, array_flip($names));
                $this->assertSameMapping(self::textMapping($expect['jar_after_logout']), $afterLogout);
                $this->assertNull(SessionCookie::joinSessionCookie($name, $afterLogout), $form);
            }
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function splitCases(): iterable
    {
        return self::casesOf('split');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function joinCases(): iterable
    {
        return self::casesOf('join');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function namesCases(): iterable
    {
        return self::casesOf('names');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function scenarioCases(): iterable
    {
        return self::casesOf('scenario');
    }

    public function testTheTableHasEachKindOfCase(): void
    {
        $counts = ['split' => 0, 'join' => 0, 'names' => 0, 'scenario' => 0];
        $ids = [];
        foreach (self::allCases() as $case) {
            $counts[$case['fn']]++;
            $ids[$case['id']] = true;
            $this->assertTrue(isset($case['error']) xor array_key_exists('expect', $case), $case['id']);
        }

        $this->assertSame(['split' => 653, 'join' => 499, 'names' => 150, 'scenario' => 41], $counts);
        $this->assertCount(1343, $ids);
    }

    // -- Properties, with a deterministic generator --

    public function testRoundTrip(): void
    {
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);

            $this->assertSame(
                $input['value'],
                SessionCookie::joinSessionCookie($input['name'], $result['cookies']),
                self::describe($input),
            );
        }
    }

    public function testJoinNeverGivesAnOldSession(): void
    {
        $kinds = [];
        foreach (self::inputs() as $input) {
            $kinds[$input['jarKind']] = true;
            // The generator knows what the start jar holds.
            $this->assertSame(
                $input['joinBefore'],
                SessionCookie::joinSessionCookie($input['name'], $input['jar']),
                self::describe($input),
            );

            $result = self::splitInput($input);
            // The application writes the cookies and does not delete the stale names.
            $jar = array_replace($input['jar'], $result['cookies']);

            $this->assertSame(
                $input['value'],
                SessionCookie::joinSessionCookie($input['name'], $jar),
                self::describe($input),
            );
        }

        ksort($kinds);
        $this->assertSame(['broken', 'chunks', 'empty', 'orphans', 'plain'], array_keys($kinds));
    }

    public function testCleanupLeavesOnlyTheWrittenCookies(): void
    {
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $written = $result['cookies'];
            $jar = array_replace(array_diff_key($input['jar'], array_flip($result['stale_names'])), $written);

            foreach ($input['isSessionName'] as $cookieName => $isSessionName) {
                if ($isSessionName) {
                    // Split gives a session cookie name in `cookies` or in `stale_names`, not in the two.
                    $this->assertTrue(
                        isset($written[$cookieName]) xor in_array($cookieName, $result['stale_names'], true),
                        self::describe($input) . ' ' . $cookieName,
                    );
                    $this->assertSame(isset($written[$cookieName]), isset($jar[$cookieName]));
                } else {
                    $this->assertNotContains($cookieName, $result['stale_names'], self::describe($input));
                    $this->assertSame($input['jar'][$cookieName], $jar[$cookieName]);
                }
            }
            $this->assertSame(
                array_values(array_unique($result['stale_names'])),
                $result['stale_names'],
                self::describe($input),
            );
            foreach ([$jar, array_keys($jar)] as $existingNames) {
                $this->assertEqualsCanonicalizing(
                    array_keys($written),
                    SessionCookie::sessionCookieNames($input['name'], $existingNames),
                    self::describe($input),
                );
            }
        }
    }

    public function testSizesAreNotLargerThanTheLimits(): void
    {
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $maxCookieSize = $input['maxCookieSize'] ?? 3936;

            $total = 2 * (count($result['cookies']) - 1);
            foreach ($result['cookies'] as $cookieName => $cookieValue) {
                $size = self::weight($cookieName) + 1 + self::weight($cookieValue);
                $this->assertLessThanOrEqual($maxCookieSize, $size, self::describe($input));
                $total += $size;
            }
            $this->assertLessThanOrEqual(self::NO_LIMIT, $total);

            // The total size is the smallest `$maxTotalSize` that split accepts.
            $this->assertSame($result, self::splitInput($input, $total), self::describe($input));
            try {
                self::splitInput($input, $total - 1);
                $this->fail('No error for a total size that is too small: ' . self::describe($input));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSmallSessionStaysOneCookie(): void
    {
        $one = 0;
        $more = 0;
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $cookies = $result['cookies'];
            $maxCookieSize = $input['maxCookieSize'] ?? 3936;

            if (self::weight($input['name']) + 1 + self::weight($input['value']) <= $maxCookieSize) {
                $one++;
                $this->assertSame([$input['name'] => $input['value']], $cookies, self::describe($input));

                continue;
            }

            $more++;
            // The chunk cookies come first, in index sequence. The head cookie is the last one.
            $count = count($cookies) - 1;
            $expectedNames = [];
            for ($index = 0; $index < $count; $index++) {
                $expectedNames[] = $input['name'] . '_' . $index;
            }
            $expectedNames[] = $input['name'];
            $this->assertSame($expectedNames, array_keys($cookies), self::describe($input));
            $this->assertSame(
                'chunks-' . $count . '-' . self::tag($input['value']),
                $cookies[$input['name']],
                self::describe($input),
            );
            $this->assertSame($input['value'], implode('', array_slice($cookies, 0, $count)));
            $this->assertNotContains('', $cookies);
        }

        $this->assertGreaterThan(200, $one);
        $this->assertGreaterThan(200, $more);
    }

    public function testLogoutLeavesNoSession(): void
    {
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $withoutDelete = array_replace($input['jar'], $result['cookies']);
            $withDelete = array_replace(
                array_diff_key($input['jar'], array_flip($result['stale_names'])),
                $result['cookies'],
            );

            foreach ([$input['jar'], $withoutDelete, $withDelete] as $jar) {
                foreach ([$jar, array_keys($jar)] as $existingNames) {
                    $names = SessionCookie::sessionCookieNames($input['name'], $existingNames);
                    $afterLogout = array_diff_key($jar, array_flip($names));

                    $this->assertNull(
                        SessionCookie::joinSessionCookie($input['name'], $afterLogout),
                        self::describe($input),
                    );
                    foreach ($input['isSessionName'] as $cookieName => $isSessionName) {
                        $this->assertSame(!$isSessionName, isset($afterLogout[$cookieName]), $cookieName);
                    }
                }
            }
        }
    }

    public function testHostileCookiesGiveNoErrorAndNoLongRunTime(): void
    {
        $start = hrtime(true);
        $tag = self::tag('abc');

        // A marker with chunks that are absent.
        $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => "chunks-3-{$tag}"]));
        $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => "chunks-3-{$tag}", 's_0' => 'a', 's_2' => 'c']));

        // 10,000 chunk cookies with no head cookie.
        $orphans = [];
        for ($index = 0; $index < 10000; $index++) {
            $orphans['s_' . $index] = 'x';
        }
        $this->assertNull(SessionCookie::joinSessionCookie('s', $orphans));
        $this->assertCount(10000, SessionCookie::sessionCookieNames('s', $orphans));
        $this->assertCount(10000, SessionCookie::sessionCookieNames('s', array_keys($orphans)));
        $stale = SessionCookie::splitSessionCookie('s', 'abc', $orphans, self::NO_LIMIT)['stale_names'];
        $this->assertCount(10000, $stale);

        // A head cookie that names 999 chunks, with 1 chunk cookie.
        $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => "chunks-999-{$tag}", 's_0' => 'abc']));
        // 999 chunk cookies with a tag that is not correct.
        $many = ['s' => "chunks-999-{$tag}"];
        for ($index = 0; $index < 999; $index++) {
            $many['s_' . $index] = str_repeat('y', 4000);
        }
        $this->assertNull(SessionCookie::joinSessionCookie('s', $many));
        // The same cookies with the correct tag.
        $many['s'] = 'chunks-999-' . self::tag(str_repeat('y', 999 * 4000));
        $this->assertSame(str_repeat('y', 999 * 4000), SessionCookie::joinSessionCookie('s', $many));

        // Very long names and values.
        $longName = str_repeat('n', 100000);
        $longValue = str_repeat("v\xFF ", 1000000);
        $this->assertSame($longValue, SessionCookie::joinSessionCookie($longName, [$longName => $longValue]));
        $this->assertNull(SessionCookie::joinSessionCookie('s', [$longName => $longValue, $longValue => 'x']));
        $this->assertSame(
            [$longName, $longName . '_7'],
            SessionCookie::sessionCookieNames($longName, [$longValue, $longName, $longName . '_7', $longName . '_x']),
        );
        $this->assertNull(
            SessionCookie::joinSessionCookie('s', ['s' => 'chunks-2-' . self::tag($longValue), 's_0' => $longValue]),
        );

        // Values that are not strings.
        $notStrings = [null, 7, 0, 1.5, true, false, ['a'], ['s' => 'abc'], new \stdClass()];
        foreach ($notStrings as $other) {
            $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => $other, 's_0' => 'abc']));
            $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => "chunks-1-{$tag}", 's_0' => $other]));
            $this->assertSame(
                'abc',
                SessionCookie::joinSessionCookie('s', ['s' => "chunks-1-{$tag}", 's_0' => 'abc', 's_1' => $other]),
            );
        }
        $this->assertSame(['s'], SessionCookie::sessionCookieNames('s', [...$notStrings, 's']));

        $seconds = (hrtime(true) - $start) / 1e9;
        $this->assertLessThan(10.0, $seconds);
    }

    public function testChunkCookiesWithNoHeadCookieGiveNull(): void
    {
        $seen = 0;
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $cookies = $result['cookies'];
            $head = $cookies[$input['name']];
            unset($cookies[$input['name']]);
            if ($cookies === []) {
                continue;
            }
            $seen++;

            // The chunk cookies of a session, with no head cookie.
            $this->assertNull(
                SessionCookie::joinSessionCookie($input['name'], $cookies),
                self::describe($input),
            );
            $this->assertNull(SessionCookie::joinSessionCookie($input['name'], [$input['name'] => ''] + $cookies));
            // A head cookie with a plain value, and the chunk cookies of an older session.
            foreach (['plain', 'chunks-2', substr($head, 0, -1), strtoupper($head)] as $plain) {
                $this->assertSame(
                    $plain,
                    SessionCookie::joinSessionCookie($input['name'], [$input['name'] => $plain] + $cookies),
                    self::describe($input),
                );
            }
        }

        $this->assertGreaterThan(200, $seen);
    }

    public function testNameWithExpressionCharactersIsPlainText(): void
    {
        // For each name: cookie names that match the name as a regular
        // expression. None of them is a session cookie name.
        $names = [
            'a*b' => ['ab', 'aab', 'b', 'ab_0', 'aab_0', 'a*b0', 'a*b_', 'a*b_x'],
            'a+b' => ['ab', 'aab', 'ab_0', 'aab_0', 'a+b_', 'a+b_1x'],
            'a|b' => ['a', 'b', 'a_0', 'b_0', 'a|b_', 'a|b_-1'],
            '^ab' => ['ab', 'ab_0', '^ab_', '^ab_0_1'],
            '*' => ['', 'a', '_0', '**', '**_0'],
            '+' => ['', '++', '_0', '++_0'],
            '^' => ['', '_0', 'a_0'],
            '|' => ['', '_0', 'a', 'a_0'],
            '^*+|' => ['', '_0', '^_0', '^*+', '|_0'],
        ];
        $value = 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        foreach ($names as $name => $others) {
            $maxCookieSize = self::weight($name) + 1 + 30;
            $jar = array_fill_keys($others, 'other');
            $jar[$name . '_0'] = 'old';
            $jar[$name . '_9'] = 'old';
            $jar[$name] = 'old';

            $this->assertSame(
                [$name . '_0', $name . '_9', $name],
                SessionCookie::sessionCookieNames($name, array_keys($jar)),
                $name,
            );
            $this->assertSame('old', SessionCookie::joinSessionCookie($name, $jar), $name);

            $result = SessionCookie::splitSessionCookie($name, $value, array_keys($jar), self::NO_LIMIT, $maxCookieSize);
            $this->assertGreaterThan(2, count($result['cookies']), $name);
            $this->assertSame([$name . '_9'], $result['stale_names'], $name);
            $jar = array_replace(array_diff_key($jar, array_flip($result['stale_names'])), $result['cookies']);
            $this->assertSame($value, SessionCookie::joinSessionCookie($name, $jar), $name);
            foreach ($others as $other) {
                $this->assertSame('other', $jar[$other], $name);
            }

            foreach (SessionCookie::sessionCookieNames($name, array_keys($jar)) as $cookieName) {
                unset($jar[$cookieName]);
            }
            $this->assertSame(array_fill_keys($others, 'other'), $jar, $name);
        }
    }

    public function testChunksOfAnotherValueGiveNull(): void
    {
        $seen = 0;
        $randomizer = new Randomizer(new Mt19937(self::SEED + 1));
        foreach (self::inputs() as $input) {
            $result = self::splitInput($input);
            $name = $input['name'];
            $cookies = $result['cookies'];
            $count = count($cookies) - 1;
            if ($count < 1) {
                continue;
            }
            $seen++;
            $label = self::describe($input);

            // The full set of cookies gives the value.
            $this->assertSame($input['value'], SessionCookie::joinSessionCookie($name, $cookies), $label);

            // One chunk has one character that is different.
            $changed = $cookies;
            $chunkName = $name . '_' . $randomizer->getInt(0, $count - 1);
            $position = $randomizer->getInt(0, strlen($changed[$chunkName]) - 1);
            $changed[$chunkName][$position] = $changed[$chunkName][$position] === 'A' ? 'B' : 'A';
            $this->assertNull(SessionCookie::joinSessionCookie($name, $changed), $label);

            // The count is correct and the tag is not.
            $wrongTag = $cookies;
            $last = substr($cookies[$name], -1);
            $wrongTag[$name] = substr($cookies[$name], 0, -1) . ($last === '0' ? '1' : '0');
            $this->assertNull(SessionCookie::joinSessionCookie($name, $wrongTag), $label);

            // The head cookie of this session, and the chunk cookies of an older session.
            // The older value is longer, so it has a chunk cookie for each index.
            $older = self::splitInput(['value' => 'A' . strrev($input['value'])] + $input)['cookies'];
            $olderHead = $older[$name];
            unset($older[$name]);
            $this->assertGreaterThanOrEqual($count, count($older), $label);
            $this->assertSame(
                self::valueOrNull($input['value'], array_slice($older, 0, $count)),
                SessionCookie::joinSessionCookie($name, array_replace($cookies, $older)),
                $label,
            );
            // The head cookie of the older session, and the chunk cookies of this session.
            $this->assertNull(
                SessionCookie::joinSessionCookie($name, [$name => $olderHead] + $cookies),
                $label,
            );
            // The chunk cookies of the two sessions together.
            $mixed = $cookies;
            $mixed[$name . '_0'] = $older[$name . '_0'];
            $this->assertSame(
                self::valueOrNull($input['value'], array_slice($mixed, 0, $count)),
                SessionCookie::joinSessionCookie($name, $mixed),
                $label,
            );
            // One chunk cookie is absent.
            $absent = $cookies;
            unset($absent[$name . '_' . ($count - 1)]);
            $this->assertNull(SessionCookie::joinSessionCookie($name, $absent), $label);
            // Two chunk cookies have the value of the other one.
            if ($count > 1) {
                $swapped = $cookies;
                $swapped[$name . '_0'] = $cookies[$name . '_1'];
                $swapped[$name . '_1'] = $cookies[$name . '_0'];
                $this->assertSame(
                    self::valueOrNull($input['value'], array_slice($swapped, 0, $count)),
                    SessionCookie::joinSessionCookie($name, $swapped),
                    $label,
                );
            }
        }

        $this->assertGreaterThan(200, $seen);
    }

    // -- Bytes that are not valid UTF-8 --

    public function testPlainHeadValueThatIsNotValidUtf8ComesBack(): void
    {
        $this->assertSame("\xFF\xFE", SessionCookie::joinSessionCookie('s', ['s' => "\xFF\xFE"]));
        $this->assertSame("caf\xE9", SessionCookie::joinSessionCookie('s', ['s' => "caf\xE9", 's_0' => 'old']));
    }

    public function testChunkValueThatIsNotValidUtf8GivesNull(): void
    {
        $sequences = [
            "\xFF\xFE",
            // A surrogate.
            "\xED\xA0\x80",
            // A form that is longer than necessary.
            "\xC0\x80",
            // A code point above U+10FFFF.
            "\xF4\x90\x80\x80",
            // A sequence with no end.
            "\xE2\x82",
        ];

        foreach ($sequences as $bytes) {
            $label = bin2hex($bytes);
            // The tag in the marker is the digest of the bytes.
            $tag = self::tag($bytes);
            $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => "chunks-1-{$tag}", 's_0' => $bytes]), $label);
            $this->assertNull(
                SessionCookie::joinSessionCookie('s', ['s' => 'chunks-1-0123456789abcdef', 's_0' => $bytes]),
                $label,
            );
            $tag = self::tag('ab' . $bytes . 'cd');
            $this->assertNull(
                SessionCookie::joinSessionCookie('s', ['s' => "chunks-3-{$tag}", 's_0' => 'ab', 's_1' => $bytes, 's_2' => 'cd']),
                $label,
            );
        }
    }

    public function testCharacterThatIsCutBetweenTwoChunksComesBack(): void
    {
        // U+1F600 has the 4 bytes F0 9F 98 80. The test is for the full value, not for one chunk.
        $value = "\xF0\x9F\x98\x80";
        $this->assertSame('f0443a342c5ef547', self::tag($value));
        $cookies = ['s' => 'chunks-2-f0443a342c5ef547', 's_0' => "\xF0\x9F", 's_1' => "\x98\x80"];

        $this->assertSame($value, SessionCookie::joinSessionCookie('s', $cookies));

        $value = "caf\xC3\xA9 \xE2\x82\xAC";
        $tag = self::tag($value);
        $cookies = ['s' => "chunks-3-{$tag}", 's_0' => "caf\xC3", 's_1' => "\xA9 \xE2", 's_2' => "\x82\xAC"];

        $this->assertSame($value, SessionCookie::joinSessionCookie('s', $cookies));
    }

    public function testJoinGivesAValueOnlyForValidUtf8(): void
    {
        $continuations = ["\x7F", "\x80", "\x8F", "\x90", "\x9F", "\xA0", "\xBF", "\xC0"];
        $sequences = [];
        for ($first = 0; $first < 256; $first++) {
            $sequences[] = chr($first);
            if ($first < 0x80) {
                continue;
            }
            for ($second = 0; $second < 256; $second++) {
                $sequences[] = chr($first) . chr($second);
            }
        }
        foreach (["\xE0", "\xE1", "\xEC", "\xED", "\xEE", "\xEF"] as $lead) {
            foreach ($continuations as $second) {
                foreach ($continuations as $third) {
                    $sequences[] = $lead . $second . $third;
                }
            }
        }
        foreach (["\xF0", "\xF1", "\xF3", "\xF4", "\xF5", "\xF7", "\xF8"] as $lead) {
            foreach ($continuations as $second) {
                foreach ($continuations as $third) {
                    $sequences[] = $lead . $second . $third;
                    foreach (["\x7F", "\x80", "\xBF", "\xC0"] as $fourth) {
                        $sequences[] = $lead . $second . $third . $fourth;
                    }
                }
            }
        }

        $valid = 0;
        foreach ($sequences as $bytes) {
            $value = 'a' . $bytes . 'z';
            $cookies = ['s' => 'chunks-2-' . self::tag($value), 's_0' => 'a' . $bytes, 's_1' => 'z'];
            $expected = self::isUtf8($bytes) ? $value : null;
            $valid += $expected === null ? 0 : 1;

            if (SessionCookie::joinSessionCookie('s', $cookies) !== $expected) {
                $this->fail('Wrong result for the bytes ' . bin2hex($bytes));
            }
        }

        $this->assertGreaterThan(30000, count($sequences));
        $this->assertGreaterThan(2000, $valid);
        $this->assertLessThan(count($sequences) / 2, $valid);
    }

    public function testCookieNameThatIsNotValidUtf8HasNoEffect(): void
    {
        $tag = self::tag('ab');
        $cookies = [
            "\xFF\xFE" => 'x',
            "s\xFF" => 'x',
            "s_\xFF" => 'x',
            "s_0\xC0" => 'x',
            's' => "chunks-2-{$tag}",
            's_0' => 'a',
            's_1' => 'b',
        ];

        $this->assertSame('ab', SessionCookie::joinSessionCookie('s', $cookies));
        $this->assertSame(['s', 's_0', 's_1'], SessionCookie::sessionCookieNames('s', $cookies));
    }

    public function testExistingNameThatIsNotValidUtf8IsNotASessionName(): void
    {
        $existingNames = ["\xFF\xFE", 's', "s\xFF", "s_\xFF", "s_1\xFE", "\xFFs_1", 's_1', "s_\xD9\xA3"];

        $this->assertSame(['s', 's_1'], SessionCookie::sessionCookieNames('s', $existingNames));
        $this->assertSame(['s', 's_1'], SessionCookie::sessionCookieNames('s', array_fill_keys($existingNames, 'x')));
        $result = SessionCookie::splitSessionCookie('s', 'abc', $existingNames, self::NO_LIMIT);
        $this->assertSame(['cookies' => ['s' => 'abc'], 'stale_names' => ['s_1']], $result);
    }

    // -- Containers --

    public function testContainerOfAWrongKindFailsLoudly(): void
    {
        $wrongContainers = [null, 's=abc', 's', '', 7, 0, 1.5, true, false, new \ArrayObject(['s' => 'abc'])];

        foreach ($wrongContainers as $container) {
            $label = get_debug_type($container);
            $this->assertInvalidArgument(
                static fn () => SessionCookie::joinSessionCookie('s', $container),
                true,
                $label,
            );
            $this->assertInvalidArgument(
                static fn () => SessionCookie::sessionCookieNames('s', $container),
                true,
                $label,
            );
            $this->assertInvalidArgument(
                static fn () => SessionCookie::splitSessionCookie('s', 'abc', $container, self::NO_LIMIT),
                true,
                $label,
            );
        }
    }

    public function testNullElementAndNullValueAreIgnored(): void
    {
        $tag = self::tag('ab');

        $this->assertSame(['s', 's_0'], SessionCookie::sessionCookieNames('s', [null, 's', null, 's_0']));
        $this->assertSame(['s', 's_0'], SessionCookie::sessionCookieNames('s', ['s' => null, 't' => null, 's_0' => null]));
        $this->assertSame(
            ['cookies' => ['s' => 'abc'], 'stale_names' => ['s_0']],
            SessionCookie::splitSessionCookie('s', 'abc', [null, 's_0', null, 's'], self::NO_LIMIT),
        );
        $this->assertNull(SessionCookie::joinSessionCookie('s', ['s' => null, 's_0' => 'a']));
        $this->assertNull(
            SessionCookie::joinSessionCookie('s', ['s' => "chunks-2-{$tag}", 's_0' => 'a', 's_1' => null]),
        );
        $this->assertSame(
            'ab',
            SessionCookie::joinSessionCookie('s', ['s' => "chunks-2-{$tag}", 's_0' => 'a', 's_1' => 'b', 's_2' => null]),
        );
    }

    public function testEachFormOfTheExistingNamesGivesTheSameNames(): void
    {
        $cookies = [
            'theme' => 'dark',
            's' => 'chunks-2-' . self::tag('ab'),
            's_0' => 'a',
            's_1' => 'b',
            'csrf' => 'x',
            's_2' => 'old',
        ];
        $expected = ['s', 's_0', 's_1', 's_2'];
        $forms = [
            'list' => $expected,
            'array_keys' => array_keys($cookies),
            'array_filter' => array_filter(array_keys($cookies), static fn (string $name): bool => $name[0] === 's'),
            'array_diff' => array_diff(array_keys($cookies), ['theme', 'csrf']),
            'array_unique' => array_unique(['theme', 's', 's', 's_0', 's_1', 'theme', 's_2', 's_0']),
            'preg_grep' => preg_grep('/\As(_[0-9]+)?\z/', array_keys($cookies)),
            'array_reverse' => array_reverse(array_reverse($expected), true),
            'cookie array' => $cookies,
        ];
        // The keys of these forms do not start at 0, or they are not all there.
        $this->assertSame([1, 2, 3, 5], array_keys($forms['array_filter']));
        $this->assertSame([1, 2, 3, 5], array_keys($forms['array_diff']));
        $this->assertSame([0, 1, 3, 4, 6], array_keys($forms['array_unique']));
        $this->assertSame([1, 2, 3, 5], array_keys($forms['preg_grep']));
        $this->assertSame([3, 2, 1, 0], array_keys($forms['array_reverse']));

        foreach ($forms as $label => $existingNames) {
            $this->assertSame($expected, SessionCookie::sessionCookieNames('s', $existingNames), $label);
            $this->assertSame(
                ['cookies' => ['s' => 'abc'], 'stale_names' => ['s_0', 's_1', 's_2']],
                SessionCookie::splitSessionCookie('s', 'abc', $existingNames, self::NO_LIMIT),
                $label,
            );
        }
    }

    public function testStringKeyMakesTheKeysTheNames(): void
    {
        // The cookie array of the request `s=v; s_0=x; 7=s_3; 0=s_9`.
        $cookies = ['s' => 'v', 's_0' => 'x', 7 => 's_3', 0 => 's_9'];

        $this->assertSame(['s', 's_0'], SessionCookie::sessionCookieNames('s', $cookies));
        $this->assertSame(
            ['cookies' => ['s' => 'abc'], 'stale_names' => ['s_0']],
            SessionCookie::splitSessionCookie('s', 'abc', $cookies, self::NO_LIMIT),
        );

        // The string key is the last one.
        $this->assertSame(['s_0'], SessionCookie::sessionCookieNames('s', [0 => 's_1', 1 => 's', 's_0' => 'x']));
        // The keys "007" and "-0" stay strings in PHP.
        $this->assertSame([], SessionCookie::sessionCookieNames('s', ['007' => 's', '-0' => 's_0']));
    }

    public function testIntegerKeysMakeTheValuesTheNames(): void
    {
        // The keys do not increase from one element to the subsequent one. The result has the sequence of the array.
        $this->assertSame(['s', 's_0'], SessionCookie::sessionCookieNames('s', [9 => 's', 3 => 's_0']));
        $this->assertSame(['s_0', 's'], SessionCookie::sessionCookieNames('s', [3 => 's_0', 9 => 's']));
        $sorted = ['s_2', 's', 's_10', 's_1'];
        arsort($sorted);
        $this->assertSame(['s_2', 's_10', 's_1', 's'], SessionCookie::sessionCookieNames('s', $sorted));
        $this->assertSame(
            ['s_0', 's_1'],
            SessionCookie::splitSessionCookie('s', 'abc', [-5 => 's_0', 9 => 's', 3 => 's_1'], self::NO_LIMIT)['stale_names'],
        );

        // An integer is never a name.
        $this->assertSame(['s_0'], SessionCookie::sessionCookieNames('s', [7, 's_0', 0, -5]));
        $this->assertSame([], SessionCookie::sessionCookieNames('s', []));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function numberNames(): iterable
    {
        foreach (['7', '0', '007', '-5', '42', '-0', '-00', '12345678901234567890'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('numberNames')]
    public function testNameThatIsANumberIsNotValid(string $name): void
    {
        $cookies = [$name => 'x', $name . '_0' => 'y'];
        $names = [$name, $name . '_0'];

        $this->assertInvalidArgument(static fn () => SessionCookie::joinSessionCookie($name, $cookies), false);
        $this->assertInvalidArgument(static fn () => SessionCookie::sessionCookieNames($name, $names), false);
        $this->assertInvalidArgument(static fn () => SessionCookie::sessionCookieNames($name, $cookies), false);
        $this->assertInvalidArgument(
            static fn () => SessionCookie::splitSessionCookie($name, 'abc', $names, self::NO_LIMIT),
            false,
        );
    }

    public function testNameThatIsNotANumberIsValid(): void
    {
        foreach (['-', '--5', '+5', '5-', '1e3', '0x7', '7_', '_7', '-5a'] as $name) {
            $this->assertSame('x', SessionCookie::joinSessionCookie($name, [$name => 'x']), $name);
            $this->assertSame([$name, $name . '_0'], SessionCookie::sessionCookieNames($name, [$name, $name . '_0']));
            $this->assertSame(
                [$name => 'abc'],
                SessionCookie::splitSessionCookie($name, 'abc', [], self::NO_LIMIT)['cookies'],
                $name,
            );
        }
    }

    public function testEachByteOfTheNameAndOfTheValue(): void
    {
        for ($code = 0; $code < 256; $code++) {
            $byte = chr($code);

            $name = 'a' . $byte . 'b';
            $nameIsValid = str_contains(self::NAME_CHARACTERS, $byte);
            try {
                $this->assertSame([$name], SessionCookie::sessionCookieNames($name, [$name]));
                $this->assertSame('x', SessionCookie::joinSessionCookie($name, [$name => 'x']));
                $this->assertTrue($nameIsValid, "name byte {$code}");
            } catch (\InvalidArgumentException) {
                $this->assertFalse($nameIsValid, "name byte {$code}");
            }

            $value = 'a' . $byte . 'b';
            $valueIsValid = str_contains(self::VALUE_CHARACTERS, $byte);
            try {
                $result = SessionCookie::splitSessionCookie('s', $value, [], self::NO_LIMIT);
                $this->assertSame(['s' => $value], $result['cookies']);
                $this->assertTrue($valueIsValid, "value byte {$code}");
            } catch (\InvalidArgumentException) {
                $this->assertFalse($valueIsValid, "value byte {$code}");
            }
        }

        $this->assertSame(74, strlen(self::NAME_CHARACTERS));
        $this->assertSame(90, strlen(self::VALUE_CHARACTERS));
    }

    public function testLongNameIsValid(): void
    {
        $name = str_repeat('n', 300);
        $value = str_repeat('v', 1000);

        $this->assertSame('x', SessionCookie::joinSessionCookie($name, [$name => 'x']));
        $this->assertSame(
            [$name, $name . '_0', $name . '_' . str_repeat('9', 300)],
            SessionCookie::sessionCookieNames($name, [$name, $name . '_0', $name . 'n', $name . '_' . str_repeat('9', 300)]),
        );
        $result = SessionCookie::splitSessionCookie($name, $value, [$name . '_5'], self::NO_LIMIT, 800);
        $this->assertSame([$name . '_0', $name . '_1', $name . '_2', $name], array_keys($result['cookies']));
        $this->assertSame([$name . '_5'], $result['stale_names']);
        $this->assertSame($value, SessionCookie::joinSessionCookie($name, $result['cookies']));
    }

    // -- Sizes --

    public function testLargeTotalSizeGivesTheSameResult(): void
    {
        if (PHP_INT_SIZE < 8) {
            $this->markTestSkipped('The integer type of this platform cannot hold the size.');
        }
        $value = str_repeat('abcdefghij', 500);

        foreach (['abc', $value] as $text) {
            $expected = SessionCookie::splitSessionCookie('s', $text, ['s_7'], 1000000);
            $this->assertSame($expected, SessionCookie::splitSessionCookie('s', $text, ['s_7'], 1000000000000));
            $this->assertSame($expected, SessionCookie::splitSessionCookie('s', $text, ['s_7'], PHP_INT_MAX));
            $this->assertSame(
                ['s' => $text],
                SessionCookie::splitSessionCookie('s', $text, [], 1000000, PHP_INT_MAX)['cookies'],
            );
        }
        $this->assertCount(3, $expected['cookies']);
    }

    public function testSizeThatIsVerySmallGivesTheError(): void
    {
        foreach ([0, -1, -3936, PHP_INT_MIN, PHP_INT_MIN + 1] as $size) {
            $this->assertInvalidArgument(
                static fn () => SessionCookie::splitSessionCookie('s', 'abc', [], self::NO_LIMIT, $size),
                false,
            );
            $this->assertInvalidArgument(
                static fn () => SessionCookie::splitSessionCookie('s', 'abc', [], $size),
                false,
            );
        }
    }

    public function testDefaultCookieSize(): void
    {
        $this->assertSame(3936, SessionCookie::DEFAULT_MAX_COOKIE_SIZE);

        $parameters = [];
        foreach ((new \ReflectionMethod(SessionCookie::class, 'splitSessionCookie'))->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter->isDefaultValueAvailable()
                ? $parameter->getDefaultValue()
                : 'required';
        }
        $this->assertSame(
            [
                'name' => 'required',
                'value' => 'required',
                'existingNames' => 'required',
                'maxTotalSize' => 'required',
                'maxCookieSize' => 3936,
            ],
            $parameters,
        );

        // The name `s`, the `=` and 3934 letters are 3936 bytes.
        $fits = str_repeat('a', 3934);
        $this->assertSame(['s' => $fits], SessionCookie::splitSessionCookie('s', $fits, [], self::NO_LIMIT)['cookies']);
        $this->assertCount(3, SessionCookie::splitSessionCookie('s', $fits . 'a', [], self::NO_LIMIT)['cookies']);
    }

    // -- The helpers and the seal methods --

    public function testSealedSessionRoundTrip(): void
    {
        $password = base64_encode(str_repeat("\x07", SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $user = ['id' => 'user_01', 'email' => 'user@example.com'];

        foreach ([100, 2000, 4000, 7000, 20000] as $tokenLength) {
            $accessToken = str_repeat('claims.', intdiv($tokenLength, 7));
            $sealed = SessionManager::sealSessionFromAuthResponse($accessToken, 'refresh', $password, $user);

            $result = SessionCookie::splitSessionCookie('wos-session', $sealed, [], self::NO_LIMIT);
            foreach ($result['cookies'] as $cookieName => $cookieValue) {
                // The size of the cookie after `rawurlencode`, which is the form that `setcookie` writes.
                $this->assertLessThanOrEqual(3936, strlen($cookieName . '=' . rawurlencode($cookieValue)));
            }
            $this->assertSame($sealed === $result['cookies']['wos-session'], strlen($sealed) < 3000);

            $joined = SessionCookie::joinSessionCookie('wos-session', $result['cookies']);
            $this->assertSame($sealed, $joined);
            $this->assertSame(
                ['access_token' => $accessToken, 'refresh_token' => 'refresh', 'user' => $user],
                SessionManager::unsealData($joined, $password),
            );
        }
    }

    public function testMarkerIsNotASealedSession(): void
    {
        $password = base64_encode(str_repeat("\x07", SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $sealed = SessionManager::sealData(['access_token' => str_repeat('a', 6000)], $password);
        $cookies = SessionCookie::splitSessionCookie('wos-session', $sealed, [], self::NO_LIMIT)['cookies'];
        $this->assertMatchesRegularExpression(self::MARKER_PATTERN, $cookies['wos-session']);

        // Code that does not join the cookies gives the marker to the unseal method.
        $this->expectException(\InvalidArgumentException::class);
        SessionManager::unsealData($cookies['wos-session'], $password);
    }

    public function testErrorHasNoCookieValueInItsTrace(): void
    {
        $before = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $secret = str_repeat('SECRET', 20);
            $errors = [];
            try {
                SessionCookie::splitSessionCookie('s', $secret, ['s' => $secret], 10);
            } catch (\InvalidArgumentException $error) {
                $errors[] = $error;
            }
            try {
                SessionCookie::splitSessionCookie('s', $secret . ' ', ['s' => $secret], self::NO_LIMIT);
            } catch (\InvalidArgumentException $error) {
                $errors[] = $error;
            }
            try {
                SessionCookie::joinSessionCookie('7', ['7' => $secret]);
            } catch (\InvalidArgumentException $error) {
                $errors[] = $error;
            }
            try {
                SessionCookie::sessionCookieNames('7', [$secret => $secret]);
            } catch (\InvalidArgumentException $error) {
                $errors[] = $error;
            }

            $this->assertCount(4, $errors);
            foreach ($errors as $error) {
                $this->assertStringNotContainsString('SECRET', $error->getMessage());
                $frames = array_filter(
                    $error->getTrace(),
                    static fn (array $frame): bool => ($frame['class'] ?? '') === SessionCookie::class,
                );
                $this->assertNotEmpty($frames);
                $this->assertStringNotContainsString('SECRET', print_r(array_column($frames, 'args'), true));
            }
        } finally {
            ini_set('zend.exception_ignore_args', (string) $before);
        }
    }

    public function testErrorTextHasNoArgumentContent(): void
    {
        $password = base64_encode(str_repeat("\x07", SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $sealed = SessionManager::sealSessionFromAuthResponse(str_repeat('claims.', 100), 'refresh', $password);
        // The `=` at the end makes the sealed session not valid as a cookie name.
        $this->assertStringEndsWith('=', $sealed);
        // A valid name and a name of digits. The test makes them from the sealed session.
        // Thus no file path has them.
        $name = 'n' . substr(hash('sha256', $sealed), 0, 30);
        $number = implode('', array_map(ord(...), str_split(substr($sealed, 0, 8))));
        $cookies = [$name => $sealed, $name . '_0' => $sealed];
        $part = substr($sealed, 0, 300);
        $marker = 'chunks-2-' . self::tag($sealed);
        $long = str_repeat($sealed, 4);
        $small = self::weight($name . '_999') + 1 + 3;
        $limit = self::NO_LIMIT;
        $split = SessionCookie::splitSessionCookie(...);
        $join = SessionCookie::joinSessionCookie(...);
        $names = SessionCookie::sessionCookieNames(...);

        $calls = [
            // The arguments `$name` and `$value` are in the wrong sequence.
            'split, the sealed session as the name' => static fn () => $split($sealed, $name, $cookies, $limit),
            'join, the sealed session as the name' => static fn () => $join($sealed, $cookies),
            'names, the sealed session as the name' => static fn () => $names($sealed, $cookies),
            // An array is in the position of a text. PHP throws `\TypeError`.
            'join, the cookie array as the name' => static fn () => $join($cookies, $name),
            'names, the cookie array as the name' => static fn () => $names($cookies, $name),
            'split, the cookie array as the value' => static fn () => $split($name, $cookies, $sealed, $limit),
            // The sealed session is in the position of a size. PHP throws `\TypeError`.
            'split, the sealed session as the total size' => static fn () => $split($name, $part, $cookies, $sealed),
            'split, the sealed session as the cookie size' => static fn () => $split($name, $part, $cookies, $limit, $sealed),
            // Each other error of the helpers.
            'join, a name of digits' => static fn () => $join($number, $cookies),
            'split, a value with a space' => static fn () => $split($name, $sealed . ' ', $cookies, $limit),
            'split, a value that is a marker' => static fn () => $split($name, $marker, $cookies, $limit),
            'split, more than 999 chunks' => static fn () => $split($name, $long, $cookies, $limit, $small),
            'split, no room for one chunk' => static fn () => $split($name, $sealed, $cookies, $limit, 1),
            'split, no room for the head cookie' => static fn () => $split($name, $part, $cookies, $limit, $small),
            'split, a total size that is too large' => static fn () => $split($name, $sealed, $cookies, 10),
        ];

        $before = [];
        $settings = ['zend.exception_ignore_args' => '0', 'zend.exception_string_param_max_len' => '1000'];
        foreach ($settings as $setting => $value) {
            $before[$setting] = ini_get($setting);
            ini_set($setting, $value);
        }
        try {
            // A control: with these settings, the text shows an argument that has no `#[\SensitiveParameter]`.
            $control = self::errorText(static fn () => self::throwWithArgument($sealed));
            $this->assertGreaterThanOrEqual(8, self::longestCommonPart($sealed, $control));

            foreach ($calls as $label => $call) {
                $text = self::errorText($call);
                foreach ([$sealed, $name, $number] as $secret) {
                    $this->assertLessThan(8, self::longestCommonPart($secret, $text), $label);
                }
            }
        } finally {
            foreach ($before as $setting => $value) {
                ini_set($setting, (string) $value);
            }
        }
    }

    public function testEachParameterThatCanHoldAnArgumentIsSensitive(): void
    {
        $examined = 0;
        $missing = [];
        foreach ((new \ReflectionClass(SessionCookie::class))->getMethods() as $method) {
            foreach ($method->getParameters() as $parameter) {
                // A private method gets each integer from the code of the helpers, not from the application.
                if ($method->isPrivate() && (string) $parameter->getType() === 'int') {
                    continue;
                }
                $examined++;
                if ($parameter->getAttributes(\SensitiveParameter::class) === []) {
                    $missing[] = $method->getName() . '($' . $parameter->getName() . ')';
                }
            }
        }

        $this->assertSame([], $missing);
        // The three public methods have 9 parameters.
        $this->assertGreaterThanOrEqual(9, $examined);
    }

    // -- Helpers of the tests --

    /**
     * @return list<array<string, mixed>>
     */
    private static function allCases(): array
    {
        static $cases = null;
        if ($cases === null) {
            $json = file_get_contents(__DIR__ . '/SessionCookie/cases.json');
            $cases = json_decode($json, true, 512, JSON_THROW_ON_ERROR)['cases'];
        }

        return $cases;
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    private static function casesOf(string $function): iterable
    {
        foreach (self::allCases() as $case) {
            if ($case['fn'] === $function) {
                yield $case['id'] => [$case];
            }
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    private function skipUnlessPlatformPermits(array $case): void
    {
        foreach ($case['requires'] ?? [] as $requirement) {
            // Each other requirement is an input that PHP can give to the method.
            if (in_array($requirement, ['size_above_int32', 'size_int64'], true) && PHP_INT_SIZE < 8) {
                $this->markTestSkipped('The integer type of this platform cannot hold the size.');
            }
        }
    }

    /**
     * Call `$call`. It must throw `\InvalidArgumentException`. If an
     * argument has a wrong type, the `\TypeError` of PHP is correct too.
     */
    private function assertInvalidArgument(callable $call, bool $wrongType, string $message = ''): void
    {
        try {
            $call();
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);

            return;
        } catch (\TypeError $error) {
            $this->assertTrue($wrongType, "TypeError for arguments of the correct types. {$message} {$error->getMessage()}");

            return;
        }

        $this->fail("The method did not throw. {$message}");
    }

    /**
     * Call `$call`. It must throw. Give the text that a log or an error
     * report can get from the error. The text has the message, the text
     * form of the error, and the arguments of each frame of the helpers.
     */
    private static function errorText(callable $call): string
    {
        try {
            $call();
        } catch (\InvalidArgumentException | \TypeError $error) {
            $frames = array_filter(
                $error->getTrace(),
                static fn (array $frame): bool => ($frame['class'] ?? '') === SessionCookie::class,
            );

            return $error->getMessage() . "\n" . $error . "\n" . print_r(array_column($frames, 'args'), true);
        }

        self::fail('The method did not throw.');
    }

    /**
     * Give the length of the longest part of `$secret` that `$text` has.
     */
    private static function longestCommonPart(string $secret, string $text): int
    {
        $longest = 0;
        $length = strlen($secret);
        for ($start = 0; $start + $longest < $length; $start++) {
            while ($start + $longest < $length && str_contains($text, substr($secret, $start, $longest + 1))) {
                $longest++;
            }
        }

        return $longest;
    }

    /**
     * Throw an error from a method whose parameter has no `#[\SensitiveParameter]`.
     */
    private static function throwWithArgument(string $argument): never
    {
        throw new \InvalidArgumentException('The argument has ' . strlen($argument) . ' bytes.');
    }

    /**
     * @param array<string, mixed> $in
     * @return array{cookies: array<string, string>, stale_names: list<string>}
     */
    private static function split(array $in, mixed $value): array
    {
        $arguments = [$in['name'], $value, $in['existing_names'], $in['max_total_size']];
        // A case with no `max_cookie_size` shows the default. A null is not "no argument".
        if (array_key_exists('max_cookie_size', $in)) {
            $arguments[] = $in['max_cookie_size'];
        }

        return SessionCookie::splitSessionCookie(...$arguments);
    }

    /**
     * Give the text of a case: a JSON string, or `{repeat, bytes, offset}`.
     */
    private static function text(mixed $spec): string
    {
        if (is_string($spec)) {
            return $spec;
        }
        $period = strlen($spec['repeat']);
        $start = ($spec['offset'] ?? 0) % $period;

        return substr(str_repeat($spec['repeat'], intdiv($start + $spec['bytes'], $period) + 1), $start, $spec['bytes']);
    }

    /**
     * Give the text of a case, or the value itself if it is not a text.
     */
    private static function textOrOther(mixed $spec): mixed
    {
        return is_string($spec) || (is_array($spec) && isset($spec['repeat'])) ? self::text($spec) : $spec;
    }

    /**
     * Give the `cookies` argument of a case. The keys and their sequence do not change.
     */
    private static function cookieArray(mixed $cookies): mixed
    {
        if (!is_array($cookies)) {
            return $cookies;
        }
        foreach ($cookies as $cookieName => $cookieValue) {
            $cookies[$cookieName] = self::textOrOther($cookieValue);
        }

        return $cookies;
    }

    /**
     * @param array<string, mixed> $mapping
     * @return array<string, string>
     */
    private static function textMapping(array $mapping): array
    {
        return array_map(self::text(...), $mapping);
    }

    /**
     * @param list<array{string, mixed}> $pairs
     * @return list<array{string, string}>
     */
    private static function expectedPairs(array $pairs): array
    {
        return array_map(static fn (array $pair): array => [$pair[0], self::text($pair[1])], $pairs);
    }

    /**
     * @param array<array-key, string> $cookies
     * @return list<array{array-key, string}>
     */
    private static function pairs(array $cookies): array
    {
        $pairs = [];
        foreach ($cookies as $cookieName => $cookieValue) {
            $pairs[] = [$cookieName, $cookieValue];
        }

        return $pairs;
    }

    /**
     * @param array<string, string> $expected
     * @param array<array-key, string> $actual
     */
    private function assertSameMapping(array $expected, array $actual): void
    {
        ksort($expected, SORT_STRING);
        ksort($actual, SORT_STRING);
        $this->assertSame($expected, $actual);
    }

    /**
     * Give the weight of a text, from an expression that is not in the SDK.
     * An ASCII letter, an ASCII digit, `-`, `_` and `.` count as 1. Each
     * other byte counts as 3.
     */
    private static function weight(string $text): int
    {
        return 3 * strlen($text) - 2 * preg_match_all('/[A-Za-z0-9._-]/', $text);
    }

    private static function tag(string $value): string
    {
        return substr(hash('sha256', $value), 0, 16);
    }

    /**
     * Give `$value` if the chunk values together are equal to it. If not, give null.
     *
     * @param array<string, string> $chunks
     */
    private static function valueOrNull(string $value, array $chunks): ?string
    {
        return implode('', $chunks) === $value ? $value : null;
    }

    /**
     * Tell if `$bytes` is valid UTF-8, with the byte ranges of RFC 3629.
     */
    private static function isUtf8(string $bytes): bool
    {
        $length = strlen($bytes);
        for ($offset = 0; $offset < $length;) {
            $first = ord($bytes[$offset]);
            if ($first < 0x80) {
                $offset++;

                continue;
            }
            [$count, $low, $high] = match (true) {
                $first >= 0xC2 && $first <= 0xDF => [1, 0x80, 0xBF],
                $first === 0xE0 => [2, 0xA0, 0xBF],
                $first === 0xED => [2, 0x80, 0x9F],
                $first >= 0xE1 && $first <= 0xEF => [2, 0x80, 0xBF],
                $first === 0xF0 => [3, 0x90, 0xBF],
                $first >= 0xF1 && $first <= 0xF3 => [3, 0x80, 0xBF],
                $first === 0xF4 => [3, 0x80, 0x8F],
                default => [0, 0, 0],
            };
            if ($count === 0 || $offset + $count >= $length) {
                return false;
            }
            for ($index = 1; $index <= $count; $index++) {
                $next = ord($bytes[$offset + $index]);
                if ($next < $low || $next > $high) {
                    return false;
                }
                [$low, $high] = [0x80, 0xBF];
            }
            $offset += $count + 1;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{cookies: array<string, string>, stale_names: list<string>}
     */
    private static function splitInput(array $input, int $maxTotalSize = self::NO_LIMIT): array
    {
        // The two forms of `$existingNames` come in turn.
        $existingNames = $input['index'] % 2 === 0 ? array_keys($input['jar']) : $input['jar'];
        if ($input['maxCookieSize'] === null) {
            return SessionCookie::splitSessionCookie($input['name'], $input['value'], $existingNames, $maxTotalSize);
        }

        return SessionCookie::splitSessionCookie(
            $input['name'],
            $input['value'],
            $existingNames,
            $maxTotalSize,
            $input['maxCookieSize'],
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function describe(array $input): string
    {
        return "input {$input['index']}: name {$input['name']}, " . strlen($input['value']) . ' bytes, size '
            . ($input['maxCookieSize'] ?? 'default') . ", jar {$input['jarKind']}";
    }

    /**
     * Give inputs for which split gives a result. The generator has a
     * fixed seed, so each run has the same inputs.
     *
     * One input has a name, a value, a size, and the cookies of a request
     * (`jar`). The generator makes each cookie name of the jar from known
     * parts. Thus `isSessionName` and `joinBefore` do not come from the
     * SDK.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private static function inputs(): \Generator
    {
        $randomizer = new Randomizer(new Mt19937(self::SEED));
        $pick = static fn (array $items): mixed => $items[$randomizer->getInt(0, count($items) - 1)];
        $random = static function (string $alphabet, int $length) use ($randomizer): string {
            $text = '';
            for ($index = 0; $index < $length; $index++) {
                $text .= $alphabet[$randomizer->getInt(0, strlen($alphabet) - 1)];
            }

            return $text;
        };

        for ($index = 0; $index < self::INPUT_COUNT; $index++) {
            // The name.
            do {
                $name = $randomizer->getInt(0, 3) === 0
                    ? $pick(['s', 'session', 'wos-session', 'a_1', 's_', 'x-y', 'S', 's_0', '-', '1e3', '+5'])
                    : $random($pick([self::NAME_CHARACTERS, "*+^|ab_-'"]), $randomizer->getInt(1, 6));
            } while (preg_match('/\A-?[0-9]+\z/', $name) === 1);

            // The size and the value.
            if ($randomizer->getInt(0, 4) === 0) {
                $maxCookieSize = null;
                $length = $randomizer->getInt(1, 12000);
            } else {
                $smallest = max(self::weight($name . '_999') + 1 + 3, self::weight($name) + 1 + 27);
                $maxCookieSize = $smallest + $randomizer->getInt(0, 40);
                $length = $randomizer->getInt(1, 5 * $maxCookieSize);
            }
            do {
                $value = $randomizer->getInt(0, 19) === 0
                    ? $pick(self::ALMOST_MARKERS)
                    : $random($pick(self::VALUE_ALPHABETS), $length);
            } while (preg_match(self::MARKER_PATTERN, $value) === 1);

            // The cookies of the request.
            $jar = [];
            $isSessionName = [];
            $joinBefore = null;
            $jarKind = $pick(['empty', 'plain', 'chunks', 'broken', 'orphans']);
            if ($jarKind !== 'empty') {
                $old = $random($pick(self::VALUE_ALPHABETS), $randomizer->getInt(3, 60));
                $parts = str_split($old, $randomizer->getInt(1, strlen($old)));
                foreach ($parts as $partIndex => $part) {
                    $jar[$name . '_' . $partIndex] = $part;
                }
                if ($jarKind === 'plain') {
                    $jar[$name] = $pick(['old', 'x', 'chunks-2', '0', ' ', "caf\xC3\xA9", '', ...self::ALMOST_MARKERS]);
                    $joinBefore = $jar[$name] === '' ? null : $jar[$name];
                } elseif ($jarKind === 'chunks') {
                    $jar[$name] = 'chunks-' . count($parts) . '-' . self::tag($old);
                    $joinBefore = $old;
                } elseif ($jarKind === 'broken') {
                    $jar[$name] = $pick([
                        'chunks-' . (count($parts) + 1) . '-' . self::tag($old),
                        'chunks-' . count($parts) . '-' . self::tag($old . 'x'),
                        'chunks-' . count($parts) . '-' . self::tag(substr($old, 1)),
                        'chunks-999-' . self::tag($old),
                    ]);
                }
                foreach (array_keys($jar) as $cookieName) {
                    $isSessionName[$cookieName] = true;
                }
            }
            for ($extra = $randomizer->getInt(0, 4); $extra > 0; $extra--) {
                // These names are session cookie names. A chunk cookie of the older session keeps its value.
                $suffix = $pick(['_007', '_01', '_1000', '_18446744073709551616', '_999', '_00', '_5']);
                $jar[$name . $suffix] ??= 'more';
                $isSessionName[$name . $suffix] = true;
            }
            for ($extra = $randomizer->getInt(0, 4); $extra > 0; $extra--) {
                $cookieName = $pick([
                    $name . '_x', $name . '_', $name . '_1_2', $name . '_-1', $name . 'X', $name . '_1x',
                    $name . '__0', $name . '_0_', $name . '_ 0', $name . "_\xD9\xA3", $name . "_\xEF\xBC\x91",
                    $name . '-0', $name . '.0', 'X' . $name, 'X' . $name . '_0', $name . "_1\n", $name . '_+1',
                    'theme@', 'csrf@_0', '@', '@_1',
                ]);
                $jar[$cookieName] = 'other';
                $isSessionName[$cookieName] = false;
            }
            // The cookies of a request have no fixed sequence.
            $names = array_keys($jar);
            $shuffled = [];
            foreach ($randomizer->shuffleArray($names) as $cookieName) {
                $shuffled[$cookieName] = $jar[$cookieName];
            }

            yield [
                'index' => $index,
                'name' => $name,
                'value' => $value,
                'maxCookieSize' => $maxCookieSize,
                'jar' => $shuffled,
                'jarKind' => $jarKind,
                'isSessionName' => $isSessionName,
                'joinBefore' => $joinBefore,
            ];
        }
    }
}
