# Momentum AMP PHP Client

An unofficial PHP 8.1+ Composer package for the [Momentum AMP Public API](https://api.momentumamp.com/) (formerly the NowCerts Public API).

It covers:

- **Authentication**: API key exchange, username/password login and refresh-token rotation, with automatic re-authentication and pluggable token storage.
- **OData lists**: a fluent query builder for every `GET /api/{ListName}` list (`InsuredDetailList`, `PolicyDetailList`, `ClaimList`, `DriverList` and the rest), with automatic pagination.
- **REST endpoints**: typed helpers for the endpoints in the v2 migration guide, plus generic `get/post/put/delete` methods so you can reach any of the 120+ endpoints.
- **Errors and retries**: typed exceptions per status code, and retries with back-off for 429, 503 and network errors (and one retry for a 500, as the API guide recommends).

## Installation

```bash
composer require sophisticatedmisfit/momentum-amp-php
```

Until the package is on Packagist, install it straight from GitHub:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/SophisticatedMisfit/momentum-amp-php" }
    ],
    "require": {
        "sophisticatedmisfit/momentum-amp-php": "^1.0"
    }
}
```

## Quick start

```php
use MomentumAmp\Client;
use MomentumAmp\Environment;

// API key: generate one in Momentum AMP under Agency Profile > Actions > API Keys.
$amp = Client::withApiKey(getenv('MOMENTUM_AMP_API_KEY'));

// Or with a username and password:
$amp = Client::withCredentials('user@agency.com', 'secret');

// Use staging (it needs its own API key):
$amp = Client::withApiKey($stagingKey, ['base_url' => Environment::STAGING]);

$insureds = $amp->list('InsuredDetailList')
    ->where('lastName', 'Smith')
    ->select(['databaseId', 'firstName', 'lastName', 'email'])
    ->orderBy('lastName')
    ->top(25)
    ->get();

foreach ($insureds as $insured) {
    echo $insured['databaseId'], ' ', $insured['lastName'], PHP_EOL;
}
```

## Authentication

The client gets a token on its first request and reuses it until it expires (tokens last 24 hours). When a token expires, or the API returns 401, the client:

1. calls `POST /api/token/refresh` with the current access token and refresh token,
2. falls back to a fresh API key exchange or login if the refresh fails,
3. retries the original request once.

Every login and refresh **invalidates the previous refresh token**, so if more than one PHP process talks to the API, share one token store between them:

```php
use MomentumAmp\Auth\FileTokenStore;

$amp = Client::withApiKey($key, [
    'token_store' => new FileTokenStore(__DIR__ . '/storage/momentum-amp.token.json'),
]);
```

For Redis, a database or a framework cache, implement `MomentumAmp\Auth\TokenStore` (`get()`, `put(Token)`, `clear()`).

You can also authenticate explicitly:

```php
$token = $amp->exchangeApiKey();   // POST /api/token/exchange-api-key
$token = $amp->login('u', 'p');    // POST /api/token
$token = $amp->refreshToken();     // POST /api/token/refresh

$token->accessToken;
$token->refreshToken;
$token->expiresAt;      // DateTimeImmutable (ExpiresIn is an absolute timestamp)
$token->isAgencyOwner;
```

Or pass a token you already have: `new Client(['token' => $accessTokenString])`.

## OData lists

Lists are read-only. Property names are **camelCase** (for example `databaseId`, `naics`).

> The API returns a 400 for list requests that have neither a `$filter` nor all of `$top`, `$skip` and `$orderby`. The builder checks this before sending and throws a `ConfigurationException` with a clear message.

```php
$query = $amp->list('PolicyDetailList')
    ->where('insuredDatabaseId', MomentumAmp\OData\Query::raw($guid)) // unquoted literal
    ->where('effectiveDate', new DateTimeImmutable('2026-01-01'), 'ge')
    ->whereIn('status', ['Active', 'Renewing'])
    ->whereContains('number', 'AUTO')
    ->filter("startswith(carrierName,'Prog')")      // raw OData; calls are AND-ed
    ->select('databaseId,number,effectiveDate')
    ->expand('agents')
    ->orderByDesc('effectiveDate')
    ->top(50)
    ->skip(0)
    ->count();                                     // include @odata.count

$page = $query->get();
$page->items;       // list of rows (arrays)
$page->totalCount;  // when ->count() is used
$page->nextLink;    // @odata.nextLink, if the server sends one

$rows  = $query->rows();    // just the rows
$first = $query->first();   // first row or null
$one   = $amp->list('ClaimList')->find($databaseId);  // GET /api/ClaimList({key})
```

### Pagination

`each()` pages through every result with `$top`/`$skip`. It needs an `orderBy()` so that pages are stable. When `top()` is set, it caps the total number of rows.

```php
foreach ($amp->list('DriverList')->where('state', 'TX')->orderBy('databaseId')->each(200) as $driver) {
    // ...
}

$all = $amp->list('ClaimList')->filter('databaseId ne null')->orderBy('databaseId')->all();
```

### OData metadata

```php
$xml = $amp->metadata(); // GET /api/$metadata
```

## REST endpoints

The typed helpers take and return plain PHP arrays shaped like the JSON in the [API reference](https://nowcerts.stoplight.io/docs/momentum-amp-public-api).

| Group | Methods |
|---|---|
| `$amp->insureds()` | `query()`, `find()`, `agents()`, `csrs()`, `claims()`, `policies()`, `contacts()`, `tags()`, `xDatesAndLinesOfBusiness()`, `agencyLocation()`, `sms()`, `uploadFile()` |
| `$amp->policies()` | `query()`, `find()`, `agents()`, `csr()`, `drivers()`, `vehicles()`, `properties()`, `lineOfBusiness()`, `agencyLocation()` |
| `$amp->policyChangeRequests()` | `query()`, `create()`, `update()`, `getEdit()`, `getXmlDataInfo()`, `applyChanges()`, `clone()`, `fillAcord175()`, `batchAssignObjects()`, `applyTag()`, `batchApplyTags()`, `batchRemoveTags()`, `batchReplaceTags()`, `batchCleanDuplicateTags()`, `deleteTag()` |
| `$amp->carriers()` / `$amp->mgas()` | `insert()`, `archive()`, `delete()` |
| `$amp->zapier()` | `insertClaimBulk()`, `insertTaskBulk()`, `insertInsuredTagBulk()`, `insertPolicyTagBulk()`, `insertDriverViolation()`, `insertTaskCategory()`, `updateQuoteToPolicy()` |
| `$amp->agencyFiles()` | `list()`, `folder()`, `rename()`, `upload()` |
| `$amp->certificates()` | `query()`, `masterQuery()`, `holdersQuery()`, `preview()`, `downloadPreview()`, `masterCoverages()` |
| `$amp->generalLiabilities()` | `create()`, `update()` |
| `$amp->tasks()` | `query()`, `updateAssignedTo()` |
| `$amp->receipts()` | `query()`, `insertOrUpdateTakePayment()` |
| `$amp->sms()` | `getMmsFile()` |

```php
// Child collections for insureds and policies (companion POST endpoints):
$vehicles = $amp->policies()->vehicles(['policyDatabaseIds' => [$policyId]]);

// File upload (multipart):
use MomentumAmp\Client;
$amp->insureds()->uploadFile([
    ['name' => 'insuredDatabaseId', 'contents' => $insuredId],
    Client::filePartFromPath('file', '/path/to/dec-page.pdf'),
]);

// Binary download:
file_put_contents('certificate.pdf', $amp->certificates()->downloadPreview($holderId));
```

### Any other endpoint

Every endpoint is reachable through the generic helpers. Paths are relative to the base URL:

```php
$amp->get('api/Some/Endpoint', ['param' => 'value']);
$amp->post('api/Some/Endpoint', ['field' => 'value']);
$amp->put('api/Some/Endpoint', $body);
$amp->delete('api/Some/Endpoint', ['id' => 123]);

// Full control (multipart, extra headers):
$amp->request('POST', 'api/Some/Endpoint', ['multipart' => [...], 'headers' => [...]]);
$response = $amp->requestRaw('GET', 'api/Some/File/123'); // PSR-7 response
```

Responses are decoded JSON arrays, the raw string for non-JSON bodies, or `null` for empty bodies.

## Errors

Every exception implements `MomentumAmp\Exception\MomentumAmpException`.

| Status | Exception | Notes |
|---|---|---|
| 400 with `Errors` | `ValidationException` | `$e->getErrors()` returns the field errors |
| 400 | `BadRequestException` | Fix the request; it is not retried |
| 401 | `AuthenticationException` | Raised after one automatic re-authentication fails |
| 403 | `ForbiddenException` | |
| 404 | `NotFoundException` | |
| 429 | `RateLimitException` | Raised after the retries run out |
| 5xx | `ServerException` | A 500 is retried once and a 503 up to `max_retries` times |
| network | `TransportException` | Retried up to `max_retries` times |
| misuse | `ConfigurationException` | For example, a list query the API would reject |

All `ApiException`s give you `getStatusCode()`, `getBody()` (the decoded JSON) and `getResponse()` (PSR-7).

```php
use MomentumAmp\Exception\ValidationException;
use MomentumAmp\Exception\MomentumAmpException;

try {
    $amp->generalLiabilities()->create($payload);
} catch (ValidationException $e) {
    print_r($e->getErrors());
} catch (MomentumAmpException $e) {
    error_log($e->getMessage());
}
```

## Configuration

```php
new Client([
    'base_url'       => Environment::PRODUCTION, // or Environment::STAGING
    'api_key'        => '...',
    'username'       => '...',
    'password'       => '...',
    'token'          => $tokenOrString,
    'token_store'    => new FileTokenStore('/path/token.json'),
    'timeout'        => 30,
    'max_retries'    => 3,
    'retry_delay_ms' => 500,           // doubles on each attempt; Retry-After is honoured
    'user_agent'     => 'my-app/1.0',
    'http_client'    => $myGuzzleClient,
]);
```

## Testing

```bash
composer install
composer test
```

The test suite uses mocked HTTP responses, so it never calls the real API.

## Notes

- This package is not affiliated with or endorsed by Momentum AMP or NowCerts.
- It is built from the public landing page, FAQ and v2 Migration Guide. Request and response bodies pass through as arrays, so new fields in the API need no code changes here.

## License

MIT
