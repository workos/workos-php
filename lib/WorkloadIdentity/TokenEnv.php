<?php

declare(strict_types=1);

// @oagen-ignore-file

namespace WorkOS\WorkloadIdentity;

/**
 * Reads the identity token from an environment variable. The variable is
 * read again on every call. White space around the token is removed, as it
 * is for a token file.
 *
 * The process that sets the variable must request the token for the audience
 * of the client, `urn:workos:client:<client_id>`.
 */
final class TokenEnv implements IdentityTokenProvider
{
    private function __construct(private readonly string $name)
    {
    }

    public static function create(string $name): self
    {
        return new self($name);
    }

    /**
     * @param string $audience Not used: the variable already holds a token.
     */
    public function getIdentityToken(string $audience): string
    {
        $value = getenv($this->name);
        if ($value === false || $value === '') {
            throw new \RuntimeException(sprintf('The identity token environment variable is not set: %s', $this->name));
        }

        $token = trim($value);
        if ($token === '') {
            throw new \RuntimeException(sprintf('The identity token environment variable is empty: %s', $this->name));
        }

        return $token;
    }
}
