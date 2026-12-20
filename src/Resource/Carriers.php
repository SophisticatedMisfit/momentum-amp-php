<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

/**
 * carrier management endpoints.
 */
final class Carriers extends AbstractResource
{
    /** POST /api/Carrier/Insert */
    public function insert(array $body): mixed
    {
        return $this->client->post('api/Carrier/Insert', $body);
    }

    /** DELETE /api/Carrier/archive */
    public function archive(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete('api/Carrier/archive', $query, $body);
    }

    /** DELETE /api/Carrier/delete */
    public function delete(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete('api/Carrier/delete', $query, $body);
    }
}
