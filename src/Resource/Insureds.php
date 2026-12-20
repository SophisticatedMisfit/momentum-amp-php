<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

/**
 * Insured (customer) data. Reads go through the InsuredDetailList OData list;
 * child collections come from the companion POST /api/Insured/* endpoints.
 */
final class Insureds extends AbstractResource
{
    /** OData query on GET /api/InsuredDetailList (replaces legacy InsuredList / GetCustomers). */
    public function query(): Query
    {
        return $this->client->list('InsuredDetailList');
    }

    /** @return array<string, mixed>|null */
    public function find(int|string $databaseId): ?array
    {
        return $this->query()->find($databaseId);
    }

    /** POST /api/Insured/InsuredAgents */
    public function agents(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredAgents', $body);
    }

    /** POST /api/Insured/InsuredCSRS */
    public function csrs(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredCSRS', $body);
    }

    /** POST /api/Insured/InsuredClaims */
    public function claims(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredClaims', $body);
    }

    /** POST /api/Insured/InsuredPolicies */
    public function policies(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredPolicies', $body);
    }

    /** POST /api/Insured/InsuredContacts */
    public function contacts(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredContacts', $body);
    }

    /** POST /api/Insured/InsuredTags */
    public function tags(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredTags', $body);
    }

    /** POST /api/Insured/InsuredXDatesAndLinesOfBusiness */
    public function xDatesAndLinesOfBusiness(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredXDatesAndLinesOfBusiness', $body);
    }

    /** POST /api/Insured/InsuredAgencyLocation */
    public function agencyLocation(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredAgencyLocation', $body);
    }

    /** POST /api/Insured/InsuredSMS (replaces legacy SMSList) */
    public function sms(array $body): mixed
    {
        return $this->client->post('api/Insured/InsuredSMS', $body);
    }

    /**
     * POST /api/Insured/UploadInsuredFile (multipart).
     *
     * @param list<array<string, mixed>> $multipart Guzzle multipart parts; build
     *        file parts with Client::filePart() / Client::filePartFromPath().
     */
    public function uploadFile(array $multipart): mixed
    {
        return $this->client->request('POST', 'api/Insured/UploadInsuredFile', ['multipart' => $multipart]);
    }
}
