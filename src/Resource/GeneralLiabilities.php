<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

final class GeneralLiabilities extends AbstractResource
{
    /** POST /api/GeneralLiabilities */
    public function create(array $body): mixed
    {
        return $this->client->post('api/GeneralLiabilities', $body);
    }

    /** PUT /api/GeneralLiabilities */
    public function update(array $body): mixed
    {
        return $this->client->put('api/GeneralLiabilities', $body);
    }
}
