<?php

declare(strict_types=1);

namespace MomentumAmp\Tests;

use GuzzleHttp\Psr7\Response;
use MomentumAmp\Auth\FileTokenStore;
use MomentumAmp\Auth\Token;
use MomentumAmp\Exception\AuthenticationException;

final class AuthTest extends TestCase
{
    public function testApiKeyIsExchangedOnceAndReused(): void
    {
        $amp = $this->client([
            self::json(self::tokenBody()),
            self::json(['value' => []]),
            self::json(['value' => []]),
        ], ['api_key' => 'k3y']);

        $amp->list('ClaimList')->filter('databaseId gt 0')->get();
        $amp->list('ClaimList')->filter('databaseId gt 0')->get();

        self::assertCount(3, $this->history);
        $ex = $this->request(0);
        self::assertSame('POST', $ex->getMethod());
        self::assertSame('/api/token/exchange-api-key', $ex->getUri()->getPath());
        self::assertSame('apiKey=k3y', $ex->getUri()->getQuery());
        self::assertFalse($ex->hasHeader('Authorization'));
        self::assertSame('Bearer access-1', $this->request(1)->getHeaderLine('Authorization'));
        self::assertSame('Bearer access-1', $this->request(2)->getHeaderLine('Authorization'));
    }

    public function testLoginSendsJsonCredentials(): void
    {
        $amp = $this->client([self::json(self::tokenBody())], ['username' => 'u', 'password' => 'p']);
        $token = $amp->login();

        $req = $this->request(0);
        self::assertSame('/api/token', $req->getUri()->getPath());
        self::assertSame(['Username' => 'u', 'Password' => 'p'], json_decode((string) $req->getBody(), true));
        self::assertSame('access-1', $token->accessToken);
        self::assertSame('refresh-1', $token->refreshToken);
        self::assertSame(1, $token->userType);
        self::assertTrue($token->isAgencyOwner);
        self::assertFalse($token->isExpired());
    }

    public function testExpiredTokenIsRefreshedWithBothTokens(): void
    {
        $expired = Token::fromArray(self::tokenBody('old-access', 'old-refresh', '-1 hour'));
        $amp = $this->client([
            self::json(self::tokenBody('new-access', 'new-refresh')),
            self::json(['value' => []]),
        ], ['token' => $expired]);

        $amp->get('api/Anything');

        $refresh = $this->request(0);
        self::assertSame('/api/token/refresh', $refresh->getUri()->getPath());
        self::assertSame(
            ['AccessToken' => 'old-access', 'RefreshToken' => 'old-refresh'],
            json_decode((string) $refresh->getBody(), true),
        );
        self::assertSame('Bearer new-access', $this->request(1)->getHeaderLine('Authorization'));
        self::assertSame('new-refresh', $amp->getTokenStore()->get()?->refreshToken);
    }

    public function testFailedRefreshFallsBackToApiKey(): void
    {
        $expired = Token::fromArray(self::tokenBody('old', 'old-r', '-1 hour'));
        $amp = $this->client([
            new Response(401),
            self::json(self::tokenBody('fresh')),
            self::json(['ok' => true]),
        ], ['token' => $expired, 'api_key' => 'k']);

        self::assertSame(['ok' => true], $amp->get('api/x'));
        self::assertSame('/api/token/exchange-api-key', $this->request(1)->getUri()->getPath());
        self::assertSame('Bearer fresh', $this->request(2)->getHeaderLine('Authorization'));
    }

    public function testUnexpected401TriggersOneReauthAndRetry(): void
    {
        $amp = $this->client([
            self::json(self::tokenBody('a1', 'r1')),
            new Response(401),
            self::json(self::tokenBody('a2', 'r2')), // refresh
            self::json(['ok' => 1]),
        ], ['api_key' => 'k']);

        self::assertSame(['ok' => 1], $amp->get('api/x'));
        self::assertSame('/api/token/refresh', $this->request(2)->getUri()->getPath());
        self::assertSame('Bearer a2', $this->request(3)->getHeaderLine('Authorization'));
    }

    public function testNoCredentialsThrows(): void
    {
        $amp = $this->client([]);
        $this->expectException(AuthenticationException::class);
        $amp->get('api/x');
    }

    public function testRawStringTokenIsUsed(): void
    {
        $amp = $this->client([self::json([])], ['token' => 'abc']);
        $amp->get('api/x');
        self::assertSame('Bearer abc', $this->request(0)->getHeaderLine('Authorization'));
    }

    public function testExpiresInParsing(): void
    {
        $iso = Token::fromArray(['AccessToken' => 'a', 'ExpiresIn' => '2030-01-01T00:00:00Z']);
        self::assertSame('2030-01-01', $iso->expiresAt?->format('Y-m-d'));

        $unix = Token::fromArray(['AccessToken' => 'a', 'ExpiresIn' => 1893456000]);
        self::assertSame('2030-01-01', $unix->expiresAt?->format('Y-m-d'));

        $seconds = Token::fromArray(['AccessToken' => 'a', 'expires_in' => 3600]);
        self::assertFalse($seconds->isExpired());
        self::assertTrue($seconds->isExpired(7200));
    }

    public function testFileTokenStoreRoundTrip(): void
    {
        $path = sys_get_temp_dir() . '/mamp-test-' . bin2hex(random_bytes(4)) . '/token.json';
        $store = new FileTokenStore($path);
        self::assertNull($store->get());

        $store->put(Token::fromArray(self::tokenBody('x', 'y')));
        $loaded = $store->get();
        self::assertSame('x', $loaded?->accessToken);
        self::assertSame('y', $loaded?->refreshToken);
        self::assertSame(0600, fileperms($path) & 0777);

        $store->clear();
        self::assertNull($store->get());
        @rmdir(dirname($path));
    }
}
