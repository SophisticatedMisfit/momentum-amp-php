<?php

declare(strict_types=1);

namespace MomentumAmp\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MomentumAmp\Client;
use MomentumAmp\Environment;
use MomentumAmp\Exception\BadRequestException;
use MomentumAmp\Exception\NotFoundException;
use MomentumAmp\Exception\RateLimitException;
use MomentumAmp\Exception\ServerException;
use MomentumAmp\Exception\TransportException;
use MomentumAmp\Exception\ValidationException;

final class HttpTest extends TestCase
{
    public function testBaseUrls(): void
    {
        self::assertSame(Environment::PRODUCTION, (new Client())->getBaseUrl());
        self::assertSame(Environment::STAGING, (new Client(['base_url' => 'https://staging-api.momentumamp.com']))->getBaseUrl());
    }

    public function testValidationErrorsAreExposed(): void
    {
        $amp = $this->client([self::json([
            'Message' => 'Validation failed',
            'Errors' => ['FirstName' => ['Required']],
        ], 400)], ['token' => 't']);

        try {
            $amp->post('api/Insured/Insert', ['x' => 1]);
            self::fail('Expected exception');
        } catch (ValidationException $e) {
            self::assertSame('Validation failed', $e->getMessage());
            self::assertSame(['FirstName' => ['Required']], $e->getErrors());
            self::assertSame(400, $e->getStatusCode());
        }
    }

    public function testPlain400And404(): void
    {
        $amp = $this->client([
            self::json(['message' => 'bad'], 400),
            self::json(['message' => 'nope'], 404),
        ], ['token' => 't']);

        try {
            $amp->get('api/a');
            self::fail();
        } catch (BadRequestException $e) {
            self::assertNotInstanceOf(ValidationException::class, $e);
            self::assertSame('bad', $e->getMessage());
        }

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('nope');
        $amp->get('api/b');
    }

    public function testRetriesRateLimitHonouringRetryAfter(): void
    {
        $amp = $this->client([
            new Response(429, ['Retry-After' => '2']),
            new Response(503),
            self::json(['ok' => true]),
        ], ['token' => 't']);

        self::assertSame(['ok' => true], $amp->get('api/x'));
        self::assertSame([2000, 1000], $this->sleeps);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $amp = $this->client([
            new Response(429),
            new Response(429),
        ], ['token' => 't', 'max_retries' => 1]);

        $this->expectException(RateLimitException::class);
        $amp->get('api/x');
    }

    public function testServerErrorRetriedOnlyOnce(): void
    {
        $amp = $this->client([
            self::json(['message' => 'Internal server error'], 500),
            self::json(['message' => 'Internal server error'], 500),
            self::json(['never' => 'reached']),
        ], ['token' => 't']);

        try {
            $amp->get('api/x');
            self::fail();
        } catch (ServerException $e) {
            self::assertSame('Internal server error', $e->getMessage());
        }
        self::assertCount(2, $this->history);
    }

    public function testNetworkErrorsAreRetriedThenWrapped(): void
    {
        $err = new ConnectException('boom', new Request('GET', 'x'));
        $amp = $this->client([$err, $err], ['token' => 't', 'max_retries' => 1]);

        $this->expectException(TransportException::class);
        $amp->get('api/x');
    }

    public function testJsonBodyAndEmptyResponse(): void
    {
        $amp = $this->client([new Response(204)], ['token' => 't']);

        self::assertNull($amp->policies()->vehicles(['policyDatabaseId' => 'abc', 'total' => 1.0]));

        $req = $this->request(0);
        self::assertSame('POST', $req->getMethod());
        self::assertSame('/api/Policy/PolicyVehicles', $req->getUri()->getPath());
        self::assertSame('application/json', $req->getHeaderLine('Content-Type'));
        self::assertSame('{"policyDatabaseId":"abc","total":1.0}', (string) $req->getBody());
    }

    public function testDeleteWithQuery(): void
    {
        $amp = $this->client([self::json(['ok' => true])], ['token' => 't']);
        $amp->carriers()->archive(['id' => 5]);

        $req = $this->request(0);
        self::assertSame('DELETE', $req->getMethod());
        self::assertSame('/api/Carrier/archive', $req->getUri()->getPath());
        self::assertSame('id=5', $req->getUri()->getQuery());
        self::assertSame('', (string) $req->getBody());
    }

    public function testRawDownload(): void
    {
        $amp = $this->client([new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.7')], ['token' => 't']);
        self::assertSame('%PDF-1.7', $amp->certificates()->downloadPreview(99));
        self::assertSame('/api/SendCertificate/DownloadPreview/99', $this->request(0)->getUri()->getPath());
    }

    public function testMultipartUpload(): void
    {
        $amp = $this->client([self::json(['ok' => true])], ['token' => 't']);
        $amp->insureds()->uploadFile([
            ['name' => 'insuredDatabaseId', 'contents' => 'abc'],
            Client::filePart('file', 'hello', 'hello.txt'),
        ]);

        $req = $this->request(0);
        self::assertStringStartsWith('multipart/form-data', $req->getHeaderLine('Content-Type'));
        $body = (string) $req->getBody();
        self::assertStringContainsString('filename="hello.txt"', $body);
        self::assertStringContainsString('hello', $body);
    }
}
