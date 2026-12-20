<?php

declare(strict_types=1);

namespace MomentumAmp\Auth;

/**
 * Persists the current token pair between requests/processes.
 *
 * Implement this against your cache, database or session so that tokens
 * (valid for 24 hours) are reused instead of logging in on every request.
 */
interface TokenStore
{
    public function get(): ?Token;

    public function put(Token $token): void;

    public function clear(): void;
}
