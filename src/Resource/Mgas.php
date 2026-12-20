<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

/**
 * MGA management endpoints.
 */
final class Mgas extends AbstractResource
{
    /** POST /api/mga/Insert */
    public function insert(array $body): mixed
    {
        return $this->client->post('api/mga/Insert', $body);
    }

    /** DELETE /api/Mga/archive */
    public function archive(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete('api/Mga/archive', $query, $body);
    }

    /** DELETE /api/Mga/delete */
    public function delete(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete('api/Mga/delete', $query, $body);
    }
}
