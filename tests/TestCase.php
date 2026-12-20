<?php

declare(strict_types=1);

namespace MomentumAmp\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use MomentumAmp\Client;
use Psr\Http\Message\RequestInterface;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** @var list<array{request: RequestInterface}> */
    protected array $history = [];
    protected MockHandler $mock;
    /** @var list<int> */
    protected array $sleeps = [];

    /**
     * @param list<Response|\Throwable> $responses
     * @param array<string, mixed> $config
     */
    protected function client(array $responses, array $config = []): Client
    {
        $this->history = [];
        $this->sleeps = [];
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        return new Client($config + [
            'http_client' => new GuzzleClient(['handler' => $stack, 'http_errors' => false]),
            'sleeper' => function (int $ms): void {
                $this->sleeps[] = $ms;
            },
        ]);
    }

    /**
     * @param array<string, mixed>|list<mixed> $data
     */
    protected static function json(array $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function tokenBody(string $access = 'access-1', string $refresh = 'refresh-1', string $expires = '+1 day'): array
    {
        return [
            'AccessToken' => $access,
            'RefreshToken' => $refresh,
            'TokenType' => 'JWT',
            'IssuedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'ExpiresIn' => (new \DateTimeImmutable($expires))->format(DATE_ATOM),
            'UserType' => 1,
            'IsAgencyOwner' => true,
        ];
    }

    protected function request(int $i): RequestInterface
    {
        return $this->history[$i]['request'];
    }
}
