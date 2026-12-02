<?php

declare(strict_types=1);

namespace WorkOS;

// Loaded only by isolated JWKS refetch tests. The clock starts at 1700000000
// and moves only when a test calls advanceSessionJwksClock().
function time(): int
{
    return advanceSessionJwksClock(0);
}

function advanceSessionJwksClock(int $seconds): int
{
    static $now = 1700000000;
    $now += $seconds;

    return $now;
}
