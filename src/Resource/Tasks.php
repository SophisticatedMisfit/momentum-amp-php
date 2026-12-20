<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

final class Tasks extends AbstractResource
{
    /** OData query on GET /api/TasksList */
    public function query(): Query
    {
        return $this->client->list('TasksList');
    }

    /** POST /api/Tasks/UpdateAssignedTo */
    public function updateAssignedTo(array $body): mixed
    {
        return $this->client->post('api/Tasks/UpdateAssignedTo', $body);
    }
}
