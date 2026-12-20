<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

/**
 * /api/PolicyChangeRequests endpoints, plus the PolicyChangeRequestList OData list.
 */
final class PolicyChangeRequests extends AbstractResource
{
    private const BASE = 'api/PolicyChangeRequests';

    public function query(): Query
    {
        return $this->client->list('PolicyChangeRequestList');
    }

    /** POST /api/PolicyChangeRequests */
    public function create(array $body): mixed
    {
        return $this->client->post(self::BASE, $body);
    }

    /** PUT /api/PolicyChangeRequests */
    public function update(array $body): mixed
    {
        return $this->client->put(self::BASE, $body);
    }

    /** GET /api/PolicyChangeRequests/GetEdit */
    public function getEdit(array $query): mixed
    {
        return $this->client->get(self::BASE . '/GetEdit', $query);
    }

    /** GET /api/PolicyChangeRequests/GetXmlDataInfo */
    public function getXmlDataInfo(array $query): mixed
    {
        return $this->client->get(self::BASE . '/GetXmlDataInfo', $query);
    }

    /** POST /api/PolicyChangeRequests/ApplyChanges */
    public function applyChanges(array $body): mixed
    {
        return $this->client->post(self::BASE . '/ApplyChanges', $body);
    }

    /** POST /api/PolicyChangeRequests/Clone */
    public function clone(array $body): mixed
    {
        return $this->client->post(self::BASE . '/Clone', $body);
    }

    /** POST /api/PolicyChangeRequests/FillAcord175 */
    public function fillAcord175(array $body): mixed
    {
        return $this->client->post(self::BASE . '/FillAcord175', $body);
    }

    /** POST /api/PolicyChangeRequests/BatchAssignObjects */
    public function batchAssignObjects(array $body): mixed
    {
        return $this->client->post(self::BASE . '/BatchAssignObjects', $body);
    }

    /** POST /api/PolicyChangeRequests/Tags/ApplyToGeneric */
    public function applyTag(array $body): mixed
    {
        return $this->client->post(self::BASE . '/Tags/ApplyToGeneric', $body);
    }

    /** POST /api/PolicyChangeRequests/Tags/BatchApplyToGeneric */
    public function batchApplyTags(array $body): mixed
    {
        return $this->client->post(self::BASE . '/Tags/BatchApplyToGeneric', $body);
    }

    /** PUT /api/PolicyChangeRequests/Tags/BatchRemoveFromGeneric */
    public function batchRemoveTags(array $body): mixed
    {
        return $this->client->put(self::BASE . '/Tags/BatchRemoveFromGeneric', $body);
    }

    /** POST /api/PolicyChangeRequests/Tags/BatchReplaceToGeneric */
    public function batchReplaceTags(array $body): mixed
    {
        return $this->client->post(self::BASE . '/Tags/BatchReplaceToGeneric', $body);
    }

    /** DELETE /api/PolicyChangeRequests/Tags/BatchCleanDuplicatesForGeneric */
    public function batchCleanDuplicateTags(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete(self::BASE . '/Tags/BatchCleanDuplicatesForGeneric', $query, $body);
    }

    /** DELETE /api/PolicyChangeRequests/Tags/DeleteFromGeneric */
    public function deleteTag(array $query = [], ?array $body = null): mixed
    {
        return $this->client->delete(self::BASE . '/Tags/DeleteFromGeneric', $query, $body);
    }
}
