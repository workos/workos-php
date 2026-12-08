<?php

declare(strict_types=1);

// @oagen-ignore-file

namespace WorkOS\WorkloadIdentity;

/**
 * A source of the workload's identity token: the JWT its platform issued.
 *
 * Implementations hold no cache and do no retries; {@see Credentials} calls
 * the provider again for every exchange attempt. They never log the token
 * and never put it in an exception.
 *
 * A plain callable that returns the token works wherever a provider is
 * accepted, so a class is only needed for something reusable. The callable
 * gets the same argument as {@see getIdentityToken()}.
 */
interface IdentityTokenProvider
{
    /**
     * @param string $audience The audience the token must carry. {@see Credentials} passes the audience of the client, `urn:workos:client:<client_id>`, which WorkOS sets from the client ID. A provider that requests a token from a platform requests it for this audience. A provider that reads a token that already exists does not use it.
     *
     * @return string The JWT. An empty string is treated as a failure.
     *
     * @throws \Throwable when the token cannot be obtained.
     */
    public function getIdentityToken(string $audience): string;
}
