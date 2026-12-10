<?php

namespace App\Services\Spatial;

use App\Exceptions\DownstreamServiceException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SpatialServiceClient
{
    private function baseUrl(): string
    {
        return rtrim((string) config('mangroscan.spatial.service_url', 'http://127.0.0.1:8001'), '/');
    }

    private function apiKey(): string
    {
        return (string) config('mangroscan.spatial.api_key', '');
    }

    private function client(?int $timeoutSeconds = null): PendingRequest
    {
        $timeout = $timeoutSeconds ?? max(5, (int) config('mangroscan.spatial.timeout_seconds', 1800));
        $connectTimeout = max(1, (int) config('mangroscan.spatial.connect_timeout_seconds', 5));
        $apiKey = trim($this->apiKey());
        if ($apiKey === '') {
            throw new DownstreamServiceException(
                'SPATIAL_SERVICE_API_KEY is not configured.',
                503,
                'SPATIAL_CONFIGURATION_ERROR',
            );
        }

        return Http::connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'X-API-Key' => $apiKey,
            ]);
    }

    private function endpoint(string $path): string
    {
        return $this->baseUrl().'/api/v1/spatial/'.ltrim($path, '/');
    }

    /** @return array<string, mixed> */
    public function uploadDataset(
        string $spatialDatasetId,
        string $filePath,
        string $fileName,
        ?string $expectedSha256 = null,
        int $maxPoints = 750_000,
        bool $autoProcess = true,
    ): array {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new DownstreamServiceException('Uploaded E57 file could not be opened on storage.', 500, 'FILE_NOT_FOUND');
        }

        try {
            $payload = [
                'dataset_id' => $spatialDatasetId,
                'max_visualization_points' => (string) $maxPoints,
                'auto_process' => $autoProcess ? 'true' : 'false',
            ];
            if ($expectedSha256 !== null && $expectedSha256 !== '') {
                $payload['expected_sha256'] = $expectedSha256;
            }

            $response = $this->client()
                ->attach('file', $handle, $fileName)
                ->post($this->endpoint('datasets/upload'), $payload);
        } finally {
            fclose($handle);
        }

        return $this->decodeOrThrow($response, allowConflict: true);
    }

    /** @return array<string, mixed> */
    public function registerDataset(
        string $spatialDatasetId,
        string $sourcePath,
        string $fileName,
        ?string $expectedSha256 = null,
        int $maxPoints = 750_000,
        bool $autoProcess = true,
    ): array {
        $body = array_filter([
            'dataset_id' => $spatialDatasetId,
            'source_path' => $sourcePath,
            'original_filename' => $fileName,
            'expected_sha256' => $expectedSha256,
            'max_visualization_points' => $maxPoints,
            'auto_process' => $autoProcess,
        ], static fn (mixed $v): bool => $v !== null);

        $response = $this->client(30)->post($this->endpoint('datasets'), $body);

        return $this->decodeOrThrow($response, allowConflict: true);
    }

    /** @return array<string, mixed> */
    public function processDataset(
        string $spatialDatasetId,
        bool $force = false,
        ?string $expectedSha256 = null,
        int $maxPoints = 750_000,
    ): array {
        $response = $this->client(30)->post(
            $this->endpoint("datasets/{$spatialDatasetId}/process"),
            array_filter([
                'force' => $force,
                'expected_sha256' => $expectedSha256,
                'max_visualization_points' => $maxPoints,
            ], static fn (mixed $v): bool => $v !== null),
        );

        return $this->decodeOrThrow($response);
    }

    /** @return array<string, mixed> */
    public function status(string $spatialDatasetId): array
    {
        return $this->decodeOrThrow(
            $this->client(15)->get($this->endpoint("datasets/{$spatialDatasetId}/status"))
        );
    }

    /** @return array<string, mixed> */
    public function manifest(string $spatialDatasetId): array
    {
        return $this->decodeOrThrow(
            $this->client(30)->get($this->endpoint("datasets/{$spatialDatasetId}/manifest"))
        );
    }

    /** @return array<string, mixed> */
    public function analysis(string $spatialDatasetId, bool $preserveObjects = false): array
    {
        return $this->decodeOrThrow(
            $this->client(60)->get($this->endpoint("datasets/{$spatialDatasetId}/analysis")),
            preserveObjects: $preserveObjects,
        );
    }

    /** @return array<string, mixed> */
    public function scenes(string $spatialDatasetId): array
    {
        return $this->decodeOrThrow(
            $this->client(20)->get($this->endpoint("datasets/{$spatialDatasetId}/scenes"))
        );
    }

    /** @return array<string, mixed> */
    public function sceneObservations(string $spatialDatasetId, string $sceneId): array
    {
        return $this->decodeOrThrow(
            $this->client(30)->get($this->endpoint("datasets/{$spatialDatasetId}/scenes/{$sceneId}/tree-observations"))
        );
    }

    /** @return array<string, mixed> */
    public function pointCloud(string $spatialDatasetId): array
    {
        return $this->decodeOrThrow(
            $this->client(20)->get($this->endpoint("datasets/{$spatialDatasetId}/point-cloud"))
        );
    }

    /** @param array<string, mixed> $query
     *  @return array<string, mixed> */
    public function trees(string $spatialDatasetId, array $query = []): array
    {
        return $this->decodeOrThrow(
            $this->client(30)->get($this->endpoint("datasets/{$spatialDatasetId}/trees"), $query),
            preserveObjects: true,
        );
    }

    /** @return array<string, mixed> */
    public function tree(string $spatialDatasetId, string $treeId): array
    {
        return $this->decodeOrThrow(
            $this->client(20)->get($this->endpoint("datasets/{$spatialDatasetId}/trees/{$treeId}")),
            preserveObjects: true,
        );
    }

    /** @return array<string, mixed> */
    public function treeInstancesPreview(string $spatialDatasetId): array
    {
        return $this->decodeOrThrow(
            $this->client(30)->get($this->endpoint("datasets/{$spatialDatasetId}/tree-instances-preview"))
        );
    }

    /** @param array<string, mixed>|null $payload
     *  @return array<string, mixed> */
    public function mutateTree(string $spatialDatasetId, string $method, string $suffix, ?array $payload = null): array
    {
        $url = $this->endpoint("datasets/{$spatialDatasetId}/".ltrim($suffix, '/'));
        $req = $this->client(90);
        $response = match (strtoupper($method)) {
            'PUT' => $req->put($url, $payload ?? []),
            'PATCH' => $req->patch($url, $payload ?? []),
            'DELETE' => $req->delete($url),
            default => $req->post($url, $payload ?? []),
        };

        return $this->decodeOrThrow($response, preserveObjects: true);
    }

    public function assetResponse(string $spatialDatasetId, string $assetPath): Response
    {
        $url = $this->baseUrl().'/outputs/spatial/'.rawurlencode($spatialDatasetId).'/'.ltrim($assetPath, '/');
        $response = $this->client(120)->get($url);
        if (! $response->successful()) {
            throw new DownstreamServiceException(
                'Spatial asset is unavailable.',
                $response->status() === 404 ? 404 : 502,
                $response->status() === 404 ? 'NOT_FOUND' : 'DOWNSTREAM_ERROR',
            );
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function decodeOrThrow(Response $response, bool $allowConflict = false, bool $preserveObjects = false): array
    {
        if ($response->successful() || ($allowConflict && $response->status() === 409)) {
            if ($preserveObjects) {
                // Preserve empty maps and other JSON objects for viewer clients.
                return (array) $response->object();
            }
            $json = $response->json();

            return is_array($json) ? $json : [];
        }

        $body = $response->json();
        $message = is_array($body)
            ? ($body['error']['message'] ?? $body['detail'] ?? 'Spatial service request failed.')
            : 'Spatial service request failed.';

        $status = $response->status();
        if ($status === 404) {
            throw new DownstreamServiceException((string) $message, 404, 'SPATIAL_NOT_FOUND');
        }
        if ($status === 415 || $status === 422) {
            throw new DownstreamServiceException((string) $message, $status, 'INVALID_E57_DATASET');
        }

        throw new DownstreamServiceException((string) $message, 502, 'SPATIAL_SERVICE_ERROR');
    }
}
