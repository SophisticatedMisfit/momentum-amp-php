<?php

declare(strict_types=1);

namespace MomentumAmp\Auth;

final class InMemoryTokenStore implements TokenStore
{
    private ?Token $token;

    public function __construct(?Token $token = null)
    {
        $this->token = $token;
    }

    public function get(): ?Token
    {
        return $this->token;
    }

    public function put(Token $token): void
    {
        $this->token = $token;
    }

    public function clear(): void
    {
        $this->token = null;
    }
}
