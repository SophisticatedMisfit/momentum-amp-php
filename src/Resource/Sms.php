<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

final class Sms extends AbstractResource
{
    /**
     * GET /api/sms/get-mms-file/{agencyId}/{fileId}
     *
     * @return string Raw file bytes.
     */
    public function getMmsFile(string $agencyId, string $fileId): string
    {
        return (string) $this->client
            ->requestRaw('GET', sprintf('api/sms/get-mms-file/%s/%s', rawurlencode($agencyId), rawurlencode($fileId)))
            ->getBody();
    }
}
