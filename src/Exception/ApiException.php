<?php

declare(strict_types=1);

namespace MomentumAmp\Exception;

use Psr\Http\Message\ResponseInterface;

/**
 * An HTTP error response from the Momentum AMP API.
 */
class ApiException extends \RuntimeException implements MomentumAmpException
{
    /**
     * @param mixed $body Decoded JSON body (array), raw string, or null.
     */
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly mixed $body = null,
        private readonly ?ResponseInterface $response = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getBody(): mixed
    {
        return $this->body;
    }

    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }

    /**
     * Map a response to the most specific exception type.
     */
    public static function fromResponse(ResponseInterface $response, mixed $body): self
    {
        $status = $response->getStatusCode();
        $message = self::extractMessage($body) ?? sprintf('HTTP %d %s', $status, $response->getReasonPhrase());

        return match (true) {
            $status === 400 && is_array($body) && isset($body['Errors']) =>
                new ValidationException($message, $status, $body, $response),
            $status === 400 => new BadRequestException($message, $status, $body, $response),
            $status === 401 => new AuthenticationException(
                $message === sprintf('HTTP %d %s', $status, $response->getReasonPhrase())
                    ? 'Unauthorized: the access token is missing, expired or invalid.'
                    : $message,
                $status,
                $body,
                $response,
            ),
            $status === 403 => new ForbiddenException($message, $status, $body, $response),
            $status === 404 => new NotFoundException($message, $status, $body, $response),
            $status === 429 => new RateLimitException($message, $status, $body, $response),
            $status >= 500 => new ServerException($message, $status, $body, $response),
            default => new self($message, $status, $body, $response),
        };
    }

    private static function extractMessage(mixed $body): ?string
    {
        if (is_array($body)) {
            foreach (['message', 'Message', 'error_description', 'error', 'title'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    return $body[$key];
                }
            }
        }
        if (is_string($body) && $body !== '' && strlen($body) < 500) {
            return $body;
        }

        return null;
    }
}
