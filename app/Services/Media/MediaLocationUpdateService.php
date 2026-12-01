<?php

namespace App\Services\Media;

use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class MediaLocationUpdateService
{
    public function __construct(
        private readonly ScopedMediaAssetService $scoped,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Update the capture coordinates and provenance source for a tenant-visible media asset.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(
        User $actor,
        string $mediaId,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): MediaAsset {
        return DB::transaction(function () use (
            $actor,
            $mediaId,
            $data,
            $ipAddress,
            $userAgent,
            $requestId,
        ): MediaAsset {
            $asset = $this->scoped->findForUpdate($actor, $mediaId);
            $previous = MediaAsset::query()->withCaptureLocationGeoJson()->findOrFail($asset->media_asset_id);
            $oldLocation = $previous->capture_location_geojson ?? $previous->capture_location;
            if (is_string($oldLocation)) {
                $oldLocation = json_decode($oldLocation, true, flags: JSON_THROW_ON_ERROR);
            }

            $point = [
                'type' => 'Point',
                'coordinates' => [
                    (float) $data['capture_location']['coordinates'][0],
                    (float) $data['capture_location']['coordinates'][1],
                ],
            ];
            $locationSource = $data['location_source'] ?? 'manual';

            $metadata = is_array($asset->metadata) ? $asset->metadata : [];
            $metadata['location_source'] = $locationSource;

            $old = [
                'capture_location' => $oldLocation,
                'location_source' => is_array($asset->metadata) ? ($asset->metadata['location_source'] ?? null) : null,
                'sync_version' => (int) $asset->sync_version,
            ];

            $asset->metadata = $metadata;
            if (DB::getDriverName() !== 'pgsql') {
                $asset->capture_location = json_encode($point, JSON_THROW_ON_ERROR);
            }
            $asset->sync_version = ((int) $asset->sync_version) + 1;
            $asset->save();

            if (DB::getDriverName() === 'pgsql') {
                DB::statement(
                    'UPDATE media_assets SET capture_location = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), updated_at = ? WHERE media_asset_id = ?',
                    [json_encode($point, JSON_THROW_ON_ERROR), now('UTC')->toIso8601String(), $asset->media_asset_id],
                );
            }

            $new = [
                'capture_location' => $point,
                'location_source' => $locationSource,
                'sync_version' => (int) $asset->sync_version,
            ];

            $this->auditLogger->record(
                action: 'media.location.update',
                tableName: 'media_assets',
                recordId: $asset->media_asset_id,
                userId: $actor->user_id,
                oldValues: $old,
                newValues: $new,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            return MediaAsset::query()
                ->withCaptureLocationGeoJson()
                ->findOrFail($asset->media_asset_id);
        });
    }
}
