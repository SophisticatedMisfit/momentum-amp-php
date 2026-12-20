<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\OData\Query;

/**
 * Certificates: preview/download plus the certificate OData lists.
 */
final class Certificates extends AbstractResource
{
    /** OData query on GET /api/CertificatesList */
    public function query(): Query
    {
        return $this->client->list('CertificatesList');
    }

    /** OData query on GET /api/MasterCertificateList */
    public function masterQuery(): Query
    {
        return $this->client->list('MasterCertificateList');
    }

    /** OData query on GET /api/CertificateHolderList */
    public function holdersQuery(): Query
    {
        return $this->client->list('CertificateHolderList');
    }

    /** POST /api/SendCertificate/PreviewCertificate */
    public function preview(array $body): mixed
    {
        return $this->client->post('api/SendCertificate/PreviewCertificate', $body);
    }

    /**
     * GET /api/SendCertificate/DownloadPreview/{historicalCertificateHolderId}
     *
     * @return string The raw file bytes (usually a PDF).
     */
    public function downloadPreview(int|string $historicalCertificateHolderId): string
    {
        return (string) $this->client
            ->requestRaw('GET', 'api/SendCertificate/DownloadPreview/' . rawurlencode((string) $historicalCertificateHolderId))
            ->getBody();
    }

    /** GET /api/MasterCertificateList/Coverages/{certificateId} */
    public function masterCoverages(int|string $certificateId): mixed
    {
        return $this->client->get('api/MasterCertificateList/Coverages/' . rawurlencode((string) $certificateId));
    }
}
