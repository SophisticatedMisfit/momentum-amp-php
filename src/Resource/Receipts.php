<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

final class Receipts extends AbstractResource
{
    /** OData query on GET /api/ReceiptsList */
    public function query(): Query
    {
        return $this->client->list('ReceiptsList');
    }

    /** POST /api/Receipt/InsertOrUpdateTakePayment (single payment; batch was removed) */
    public function insertOrUpdateTakePayment(array $body): mixed
    {
        return $this->client->post('api/Receipt/InsertOrUpdateTakePayment', $body);
    }
}
