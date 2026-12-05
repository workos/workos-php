<?php

declare(strict_types=1);

namespace phpseclib3\Crypt;

// Only an isolated session test loads this file. The JWT library uses the
// phpseclib package for its RSASSA-PSS algorithm. These classes take the
// place of that package. The loader records each key that it gets. It
// verifies no signature.
final class RSA
{
}

final class PublicKeyLoader
{
    /**
     * @var list<mixed>
     */
    public static array $keys = [];

    public static function load(mixed $key): never
    {
        self::$keys[] = $key;

        throw new \RuntimeException('These classes verify no signature.');
    }
}
