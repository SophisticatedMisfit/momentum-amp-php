<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

/**
 * /api/Zapier/* bulk and helper endpoints.
 */
final class Zapier extends AbstractResource
{
    /** POST /api/Zapier/InsertClaimBulk */
    public function insertClaimBulk(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertClaimBulk', $body);
    }

    /** POST /api/Zapier/InsertTaskBulk */
    public function insertTaskBulk(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertTaskBulk', $body);
    }

    /** POST /api/Zapier/InsertInsuredTagBulk */
    public function insertInsuredTagBulk(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertInsuredTagBulk', $body);
    }

    /** POST /api/Zapier/InsertPolicyTagBulk */
    public function insertPolicyTagBulk(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertPolicyTagBulk', $body);
    }

    /** POST /api/Zapier/InsertDriverViolation */
    public function insertDriverViolation(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertDriverViolation', $body);
    }

    /** POST /api/Zapier/InsertTaskCategory */
    public function insertTaskCategory(array $body): mixed
    {
        return $this->client->post('api/Zapier/InsertTaskCategory', $body);
    }

    /** POST /api/Zapier/UpdateQuoteToPolicy */
    public function updateQuoteToPolicy(array $body): mixed
    {
        return $this->client->post('api/Zapier/UpdateQuoteToPolicy', $body);
    }
}
