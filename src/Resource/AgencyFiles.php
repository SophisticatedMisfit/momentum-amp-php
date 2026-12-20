<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

/**
 * Agency file management (/api/Agency/*).
 */
final class AgencyFiles extends AbstractResource
{
    /** GET /api/Agency/GetAgencyFilesList */
    public function list(array $query = []): mixed
    {
        return $this->client->get('api/Agency/GetAgencyFilesList', $query);
    }

    /** GET /api/Agency/GetAgencyFilesFolder */
    public function folder(array $query = []): mixed
    {
        return $this->client->get('api/Agency/GetAgencyFilesFolder', $query);
    }

    /** POST /api/Agency/RenameFileOrFolder */
    public function rename(array $body): mixed
    {
        return $this->client->post('api/Agency/RenameFileOrFolder', $body);
    }

    /**
     * POST (or PUT) /api/Agency/UploadAgencyFilesFolderFile (multipart).
     *
     * @param list<array<string, mixed>> $multipart
     */
    public function upload(array $multipart, string $method = 'POST'): mixed
    {
        return $this->client->request(strtoupper($method), 'api/Agency/UploadAgencyFilesFolderFile', ['multipart' => $multipart]);
    }
}
