<?php

declare(strict_types=1);

namespace MomentumAmp\Auth;

/**
 * Stores the token pair as JSON in a file (written atomically, mode 0600).
 * Handy for cron jobs and CLI scripts.
 */
final class FileTokenStore implements TokenStore
{
    public function __construct(private readonly string $path)
    {
    }

    public function get(): ?Token
    {
        if (!is_file($this->path)) {
            return null;
        }
        $json = @file_get_contents($this->path);
        if ($json === false || $json === '') {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        try {
            return Token::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function put(Token $token): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Could not create directory "%s".', $dir));
        }
        $tmp = tempnam($dir, 'mamp');
        if ($tmp === false) {
            throw new \RuntimeException(sprintf('Could not create temp file in "%s".', $dir));
        }
        file_put_contents($tmp, json_encode($token->toArray(), JSON_THROW_ON_ERROR));
        chmod($tmp, 0600);
        if (!rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Could not write token file "%s".', $this->path));
        }
    }

    public function clear(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }
    }
}
