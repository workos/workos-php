<?php

declare(strict_types=1);

// @oagen-ignore-file

namespace WorkOS\WorkloadIdentity;

/**
 * Reads the identity token from a file that another process writes, such as
 * a sidecar or an earlier CI step that fetches a new token. The file is read
 * again on every call, so a new token is picked up without a restart.
 *
 * The process that writes the file must request the token for the audience
 * of the client, `urn:workos:client:<client_id>`.
 */
final class TokenFile implements IdentityTokenProvider
{
    private function __construct(private readonly string $path)
    {
    }

    public static function create(string $path): self
    {
        return new self($path);
    }

    /**
     * @param string $audience Not used: the file already holds a token.
     */
    public function getIdentityToken(string $audience): string
    {
        $contents = is_file($this->path) ? @file_get_contents($this->path) : false;
        if ($contents === false) {
            throw new \RuntimeException(sprintf('The identity token file could not be read: %s', $this->path));
        }

        $token = trim($contents);
        if ($token === '') {
            throw new \RuntimeException(sprintf('The identity token file is empty: %s', $this->path));
        }

        return $token;
    }
}
