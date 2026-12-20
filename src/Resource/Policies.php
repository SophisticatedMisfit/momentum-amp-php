<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

/**
 * Policy data. Reads go through the PolicyDetailList OData list; child
 * collections come from the companion POST /api/Policy/* endpoints.
 */
final class Policies extends AbstractResource
{
    /** OData query on GET /api/PolicyDetailList (replaces legacy PolicyList / FindPolicies). */
    public function query(): Query
    {
        return $this->client->list('PolicyDetailList');
    }

    /** @return array<string, mixed>|null */
    public function find(int|string $databaseId): ?array
    {
        return $this->query()->find($databaseId);
    }

    /** POST /api/Policy/PolicyAgents */
    public function agents(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyAgents', $body);
    }

    /** POST /api/Policy/PolicyCSR */
    public function csr(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyCSR', $body);
    }

    /** POST /api/Policy/PolicyDrivers */
    public function drivers(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyDrivers', $body);
    }

    /** POST /api/Policy/PolicyVehicles */
    public function vehicles(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyVehicles', $body);
    }

    /** POST /api/Policy/PolicyProperties */
    public function properties(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyProperties', $body);
    }

    /** POST /api/Policy/PolicyLineOfBusiness */
    public function lineOfBusiness(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyLineOfBusiness', $body);
    }

    /** POST /api/Policy/PolicyAgencyLocation */
    public function agencyLocation(array $body): mixed
    {
        return $this->client->post('api/Policy/PolicyAgencyLocation', $body);
    }
}
