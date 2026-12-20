<?php

declare(strict_types=1);

namespace MomentumAmp;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use MomentumAmp\Auth\InMemoryTokenStore;
use MomentumAmp\Auth\Token;
use MomentumAmp\Auth\TokenStore;
use MomentumAmp\Exception\ApiException;
use MomentumAmp\Exception\AuthenticationException;
use MomentumAmp\Exception\ConfigurationException;
use MomentumAmp\Exception\TransportException;
use MomentumAmp\OData\Query;
use MomentumAmp\Resource;
use Psr\Http\Message\ResponseInterface;

/**
 * Client for the Momentum AMP Public API.
 *
 * Quick start:
 *
 *     $amp = MomentumAmp\Client::withApiKey('your-api-key');
 *     $insureds = $amp->list('InsuredDetailList')
 *         ->filter("lastName eq 'Smith'")
 *         ->top(25)
 *         ->get();
 *
 * Config options (all optional):
 *  - base_url       string  Defaults to Environment::PRODUCTION.
 *  - api_key        string  Exchanged for a JWT via /api/token/exchange-api-key.
 *  - username       string  Used with password for /api/token.
 *  - password       string
 *  - token          Token|string  An existing token (or raw access token string).
 *  - token_store    TokenStore    Where to persist tokens. Defaults to in-memory.
 *  - http_client    GuzzleHttp\ClientInterface  Your own Guzzle client.
 *  - timeout        float   Request timeout in seconds (default 30).
 *  - max_retries    int     Retries for 429/503/network errors (default 3). 500s are retried once.
 *  - retry_delay_ms int     Base back-off delay (default 500, doubles per attempt).
 *  - user_agent     string
 *  - sleeper        callable(int $milliseconds): void  Override sleeping (tests).
 */
class Client
{
    public const VERSION = '1.0.0';

    private ClientInterface $http;
    private TokenStore $tokenStore;
    private string $baseUrl;
    private ?string $apiKey;
    private ?string $username;
    private ?string $password;
    private int $maxRetries;
    private int $retryDelayMs;
    /** @var callable(int): void */
    private $sleeper;

    /** @var array<string, object> */
    private array $resources = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        $this->baseUrl = rtrim((string) ($config['base_url'] ?? Environment::PRODUCTION), '/') . '/';
        $this->apiKey = isset($config['api_key']) ? (string) $config['api_key'] : null;
        $this->username = isset($config['username']) ? (string) $config['username'] : null;
        $this->password = isset($config['password']) ? (string) $config['password'] : null;
        $this->maxRetries = max(0, (int) ($config['max_retries'] ?? 3));
        $this->retryDelayMs = max(0, (int) ($config['retry_delay_ms'] ?? 500));
        $this->sleeper = $config['sleeper'] ?? static function (int $ms): void {
            usleep($ms * 1000);
        };

        $store = $config['token_store'] ?? new InMemoryTokenStore();
        if (!$store instanceof TokenStore) {
            throw new ConfigurationException('token_store must implement ' . TokenStore::class);
        }
        $this->tokenStore = $store;

        if (isset($config['token'])) {
            $token = $config['token'];
            if (is_string($token)) {
                $token = new Token($token);
            }
            if (!$token instanceof Token) {
                throw new ConfigurationException('token must be a string or ' . Token::class);
            }
            $this->tokenStore->put($token);
        }

        $this->http = $config['http_client'] ?? new GuzzleClient([
            'timeout' => (float) ($config['timeout'] ?? 30),
            'http_errors' => false,
            'headers' => [
                'User-Agent' => (string) ($config['user_agent'] ?? 'momentum-amp-php/' . self::VERSION),
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function withApiKey(string $apiKey, array $config = []): self
    {
        return new self(['api_key' => $apiKey] + $config);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function withCredentials(string $username, string $password, array $config = []): self
    {
        return new self(['username' => $username, 'password' => $password] + $config);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getTokenStore(): TokenStore
    {
        return $this->tokenStore;
    }

    // ---------------------------------------------------------------------
    // Authentication
    // ---------------------------------------------------------------------

    /**
     * POST /api/token with username + password. Stores and returns the token.
     */
    public function login(?string $username = null, ?string $password = null): Token
    {
        $username ??= $this->username;
        $password ??= $this->password;
        if ($username === null || $password === null) {
            throw new ConfigurationException('A username and password are required to log in.');
        }

        $data = $this->send('POST', 'api/token', ['json' => ['Username' => $username, 'Password' => $password]], false);

        return $this->storeToken($data);
    }

    /**
     * POST /api/token/exchange-api-key?apiKey=... Stores and returns the token.
     */
    public function exchangeApiKey(?string $apiKey = null): Token
    {
        $apiKey ??= $this->apiKey;
        if ($apiKey === null) {
            throw new ConfigurationException('An API key is required.');
        }

        $data = $this->send('POST', 'api/token/exchange-api-key', ['query' => ['apiKey' => $apiKey]], false);

        return $this->storeToken($data);
    }

    /**
     * POST /api/token/refresh with the current (possibly expired) access
     * token and its refresh token. Stores and returns the new pair.
     */
    public function refreshToken(?Token $token = null): Token
    {
        $token ??= $this->tokenStore->get();
        if ($token === null || $token->refreshToken === null) {
            throw new ConfigurationException('No refresh token is available.');
        }

        $data = $this->send('POST', 'api/token/refresh', ['json' => [
            'AccessToken' => $token->accessToken,
            'RefreshToken' => $token->refreshToken,
        ]], false);

        return $this->storeToken($data);
    }

    /**
     * Return a valid token, refreshing or re-authenticating when needed.
     */
    public function getToken(): Token
    {
        $token = $this->tokenStore->get();
        if ($token !== null && !$token->isExpired()) {
            return $token;
        }

        return $this->reauthenticate($token);
    }

    /**
     * Forget the stored token.
     */
    public function logout(): void
    {
        $this->tokenStore->clear();
    }

    private function reauthenticate(?Token $current): Token
    {
        if ($current !== null && $current->refreshToken !== null) {
            try {
                return $this->refreshToken($current);
            } catch (AuthenticationException) {
                // Refresh token was rotated or revoked; fall through to a fresh login.
            } catch (ApiException $e) {
                if ($e->getStatusCode() !== 400) {
                    throw $e;
                }
            }
        }

        if ($this->apiKey !== null) {
            return $this->exchangeApiKey();
        }
        if ($this->username !== null && $this->password !== null) {
            return $this->login();
        }

        $this->tokenStore->clear();
        throw new AuthenticationException(
            'No valid token and no credentials configured. Provide api_key, username/password or token.',
            401,
        );
    }

    /**
     * @param mixed $data
     */
    private function storeToken(mixed $data): Token
    {
        if (!is_array($data)) {
            throw new AuthenticationException('Unexpected token response from the API.', 401, $data);
        }
        $token = Token::fromArray($data);
        $this->tokenStore->put($token);

        return $token;
    }

    // ---------------------------------------------------------------------
    // OData lists
    // ---------------------------------------------------------------------

    /**
     * Start an OData query against GET /api/{listName}, e.g.
     * 'InsuredDetailList', 'PolicyDetailList', 'ClaimList', 'DriverList'.
     */
    public function list(string $listName): Query
    {
        return new Query($this, $listName);
    }

    /**
     * GET /api/$metadata: the OData service metadata document (XML).
     */
    public function metadata(): string
    {
        return (string) $this->requestRaw('GET', 'api/$metadata')->getBody();
    }

    // ---------------------------------------------------------------------
    // Typed resource groups
    // ---------------------------------------------------------------------

    public function insureds(): Resource\Insureds
    {
        return $this->resource(Resource\Insureds::class);
    }

    public function policies(): Resource\Policies
    {
        return $this->resource(Resource\Policies::class);
    }

    public function policyChangeRequests(): Resource\PolicyChangeRequests
    {
        return $this->resource(Resource\PolicyChangeRequests::class);
    }

    public function carriers(): Resource\Carriers
    {
        return $this->resource(Resource\Carriers::class);
    }

    public function mgas(): Resource\Mgas
    {
        return $this->resource(Resource\Mgas::class);
    }

    public function zapier(): Resource\Zapier
    {
        return $this->resource(Resource\Zapier::class);
    }

    public function agencyFiles(): Resource\AgencyFiles
    {
        return $this->resource(Resource\AgencyFiles::class);
    }

    public function certificates(): Resource\Certificates
    {
        return $this->resource(Resource\Certificates::class);
    }

    public function generalLiabilities(): Resource\GeneralLiabilities
    {
        return $this->resource(Resource\GeneralLiabilities::class);
    }

    public function tasks(): Resource\Tasks
    {
        return $this->resource(Resource\Tasks::class);
    }

    public function sms(): Resource\Sms
    {
        return $this->resource(Resource\Sms::class);
    }

    public function receipts(): Resource\Receipts
    {
        return $this->resource(Resource\Receipts::class);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function resource(string $class): object
    {
        return $this->resources[$class] ??= new $class($this);
    }

    // ---------------------------------------------------------------------
    // Generic HTTP helpers: reach any of the 120+ endpoints
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $query
     */
    public function get(string $path, array $query = []): mixed
    {
        return $this->request('GET', $path, ['query' => $query]);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function post(string $path, mixed $body = null, array $query = []): mixed
    {
        return $this->request('POST', $path, ['json' => $body, 'query' => $query]);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function put(string $path, mixed $body = null, array $query = []): mixed
    {
        return $this->request('PUT', $path, ['json' => $body, 'query' => $query]);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function patch(string $path, mixed $body = null, array $query = []): mixed
    {
        return $this->request('PATCH', $path, ['json' => $body, 'query' => $query]);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function delete(string $path, array $query = [], mixed $body = null): mixed
    {
        return $this->request('DELETE', $path, ['json' => $body, 'query' => $query]);
    }

    /**
     * Send an authenticated request and return the decoded JSON body
     * (array/scalar), the raw string for non-JSON bodies, or null when empty.
     *
     * $options:
     *  - query     array<string, scalar|null>
     *  - json      mixed   (null = no body)
     *  - multipart array   (Guzzle multipart format)
     *  - headers   array<string, string>
     *
     * @param array<string, mixed> $options
     */
    public function request(string $method, string $path, array $options = []): mixed
    {
        return $this->send($method, $path, $options, true);
    }

    /**
     * Same as request() but returns the PSR-7 response untouched (for file
     * downloads). Error statuses still throw.
     *
     * @param array<string, mixed> $options
     */
    public function requestRaw(string $method, string $path, array $options = []): ResponseInterface
    {
        return $this->dispatch($method, $path, $options, true);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function send(string $method, string $path, array $options, bool $authenticated): mixed
    {
        return self::decode($this->dispatch($method, $path, $options, $authenticated));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function dispatch(string $method, string $path, array $options, bool $authenticated): ResponseInterface
    {
        $response = $this->sendWithRetries($method, $path, $options, $authenticated);

        // One automatic re-auth on 401: the token may have been revoked or
        // rotated by another process sharing the same refresh token.
        if ($authenticated && $response->getStatusCode() === 401) {
            $this->reauthenticate($this->tokenStore->get());
            $response = $this->sendWithRetries($method, $path, $options, true);
        }

        if ($response->getStatusCode() >= 400) {
            throw ApiException::fromResponse($response, self::decode($response));
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function sendWithRetries(string $method, string $path, array $options, bool $authenticated): ResponseInterface
    {
        $attempt = 0;
        $serverErrorRetried = false;

        while (true) {
            try {
                $response = $this->http->request($method, $this->buildUri($path, $options['query'] ?? []), $this->buildOptions($options, $authenticated));
            } catch (ConnectException $e) {
                if ($attempt++ < $this->maxRetries) {
                    $this->pause($attempt, null);
                    continue;
                }
                throw new TransportException($e->getMessage(), 0, $e);
            } catch (GuzzleException $e) {
                throw new TransportException($e->getMessage(), 0, $e);
            }

            $status = $response->getStatusCode();

            if (($status === 429 || $status === 503) && $attempt++ < $this->maxRetries) {
                $this->pause($attempt, $response);
                continue;
            }
            // The API guide says: retry a 500 once, then report it.
            if ($status === 500 && !$serverErrorRetried && $this->maxRetries > 0) {
                $serverErrorRetried = true;
                $attempt++;
                $this->pause($attempt, null);
                continue;
            }

            return $response;
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildOptions(array $options, bool $authenticated): array
    {
        $headers = ['Accept' => 'application/json'] + ($options['headers'] ?? []);

        if ($authenticated) {
            // The API returns TokenType "JWT"; the scheme must be "Bearer".
            $headers['Authorization'] = 'Bearer ' . $this->getToken()->accessToken;
        }

        $guzzle = ['headers' => $headers, 'http_errors' => false];

        if (isset($options['multipart'])) {
            $guzzle['multipart'] = $options['multipart'];
        } elseif (array_key_exists('json', $options) && $options['json'] !== null) {
            $guzzle['body'] = json_encode($options['json'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            $guzzle['headers']['Content-Type'] = 'application/json';
        } elseif (isset($options['body'])) {
            $guzzle['body'] = $options['body'];
        }

        return $guzzle;
    }

    /**
     * Build the URL ourselves so OData "$" option names stay literal and
     * spaces are encoded as %20 rather than "+".
     *
     * @param array<string, mixed> $query
     */
    private function buildUri(string $path, array $query): string
    {
        $uri = $this->baseUrl . ltrim($path, '/');

        $pairs = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            foreach ((array) $value as $v) {
                if (is_bool($v)) {
                    $v = $v ? 'true' : 'false';
                }
                $pairs[] = str_replace('%24', '$', rawurlencode((string) $key)) . '=' . rawurlencode((string) $v);
            }
        }

        if ($pairs !== []) {
            $uri .= (str_contains($uri, '?') ? '&' : '?') . implode('&', $pairs);
        }

        return $uri;
    }

    private function pause(int $attempt, ?ResponseInterface $response): void
    {
        $delay = $this->retryDelayMs * (2 ** max(0, $attempt - 1));

        if ($response !== null && $response->hasHeader('Retry-After')) {
            $retryAfter = trim($response->getHeaderLine('Retry-After'));
            if (ctype_digit($retryAfter)) {
                $delay = (int) $retryAfter * 1000;
            } elseif (($ts = strtotime($retryAfter)) !== false) {
                $delay = max(0, ($ts - time()) * 1000);
            }
        }

        // Cap individual waits at 60 seconds.
        ($this->sleeper)(min($delay, 60_000));
    }

    private static function decode(ResponseInterface $response): mixed
    {
        $body = (string) $response->getBody();
        if ($response->getBody()->isSeekable()) {
            $response->getBody()->rewind();
        }
        if ($body === '') {
            return null;
        }

        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        $looksJson = str_contains($contentType, 'json') || $contentType === ''
            || in_array($body[0], ['{', '['], true);

        if ($looksJson) {
            try {
                return json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            } catch (\JsonException) {
                // fall through and return raw body
            }
        }

        return $body;
    }

    /**
     * Build a multipart part from in-memory contents or a stream.
     *
     * @param string|resource|\Psr\Http\Message\StreamInterface $contents
     * @return array<string, mixed>
     */
    public static function filePart(string $name, mixed $contents, string $filename): array
    {
        return ['name' => $name, 'contents' => $contents, 'filename' => $filename];
    }

    /**
     * Build a multipart part from a file on disk.
     *
     * @return array<string, mixed>
     */
    public static function filePartFromPath(string $name, string $path, ?string $filename = null): array
    {
        return self::filePart($name, Utils::tryFopen($path, 'r'), $filename ?? basename($path));
    }
}
