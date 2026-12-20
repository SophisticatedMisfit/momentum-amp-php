<?php

declare(strict_types=1);

namespace MomentumAmp\Auth;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * An access/refresh token pair returned by /api/token, /api/token/refresh
 * or /api/token/exchange-api-key.
 *
 * Note: every login or refresh invalidates the previous refresh token, so
 * always persist the newest pair together.
 */
final class Token
{
    public function __construct(
        public readonly string $accessToken,
        public readonly ?string $refreshToken = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly ?DateTimeImmutable $issuedAt = null,
        public readonly string $tokenType = 'JWT',
        public readonly ?int $userType = null,
        public readonly ?bool $isAgencyOwner = null,
        /** @var array<string, mixed> */
        public readonly array $raw = [],
    ) {
    }

    /**
     * Build a token from the API's PascalCase response body. camelCase and
     * legacy snake_case keys are accepted too, to be forgiving.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $get = static function (array $data, string ...$keys): mixed {
            foreach ($keys as $key) {
                if (array_key_exists($key, $data) && $data[$key] !== null) {
                    return $data[$key];
                }
            }
            return null;
        };

        $access = $get($data, 'AccessToken', 'accessToken', 'access_token');
        if (!is_string($access) || $access === '') {
            throw new \InvalidArgumentException('Token response did not contain an access token.');
        }

        $issuedAt = self::parseTime($get($data, 'IssuedAt', 'issuedAt', 'issued_at'), null);
        $expiresAt = self::parseTime($get($data, 'ExpiresIn', 'expiresIn', 'expires_in', 'ExpiresAt', 'expiresAt'), $issuedAt);

        $userType = $get($data, 'UserType', 'userType');
        $owner = $get($data, 'IsAgencyOwner', 'isAgencyOwner');

        return new self(
            accessToken: $access,
            refreshToken: ($r = $get($data, 'RefreshToken', 'refreshToken', 'refresh_token')) !== null ? (string) $r : null,
            expiresAt: $expiresAt,
            issuedAt: $issuedAt,
            tokenType: (string) ($get($data, 'TokenType', 'tokenType', 'token_type') ?? 'JWT'),
            userType: $userType !== null ? (int) $userType : null,
            isAgencyOwner: $owner !== null ? (bool) $owner : null,
            raw: $data,
        );
    }

    /**
     * True when the token is expired or will expire within $leewaySeconds.
     * Tokens with unknown expiry are treated as valid.
     */
    public function isExpired(int $leewaySeconds = 60, ?DateTimeInterface $now = null): bool
    {
        if ($this->expiresAt === null) {
            return false;
        }
        $now ??= new DateTimeImmutable();

        return $this->expiresAt->getTimestamp() - $leewaySeconds <= $now->getTimestamp();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'AccessToken' => $this->accessToken,
            'RefreshToken' => $this->refreshToken,
            'TokenType' => $this->tokenType,
            'IssuedAt' => $this->issuedAt?->format(DATE_ATOM),
            'ExpiresIn' => $this->expiresAt?->format(DATE_ATOM),
            'UserType' => $this->userType,
            'IsAgencyOwner' => $this->isAgencyOwner,
        ];
    }

    /**
     * The new API returns ExpiresIn as an absolute timestamp. For safety we
     * also handle unix timestamps and (legacy) relative seconds.
     */
    private static function parseTime(mixed $value, ?DateTimeImmutable $base): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $n = (int) $value;
            // Anything that looks like a unix timestamp is absolute.
            if ($n > 1_000_000_000) {
                // Milliseconds?
                if ($n > 100_000_000_000) {
                    $n = intdiv($n, 1000);
                }
                return (new DateTimeImmutable())->setTimestamp($n);
            }
            // Otherwise treat as a duration in seconds.
            return ($base ?? new DateTimeImmutable())->modify(sprintf('+%d seconds', $n));
        }

        if (is_string($value)) {
            try {
                return new DateTimeImmutable($value);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}
