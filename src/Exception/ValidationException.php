<?php

declare(strict_types=1);

namespace MomentumAmp\Exception;

/**
 * 400 with { "Message": "Validation failed", "Errors": { field: [messages] } }.
 */
class ValidationException extends BadRequestException
{
    /**
     * @return array<string, mixed>
     */
    public function getErrors(): array
    {
        $body = $this->getBody();

        return is_array($body) && is_array($body['Errors'] ?? null) ? $body['Errors'] : [];
    }
}
