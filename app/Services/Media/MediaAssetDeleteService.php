<?php

namespace App\Services\Media;

use App\Exceptions\WorkflowConflictException;
use App\Models\MediaAsset;
use App\Models\TreeObservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class MediaAssetDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        MediaAsset $media,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        if ($media->processing_status === 'processing') {
            throw new WorkflowConflictException(
                'Cannot delete a media asset that is currently being processed.',
                ['media_asset_id' => $media->media_asset_id, 'processing_status' => $media->processing_status]
            );
        }

        DB::transaction(function () use ($media, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'media_asset_id' => $media->media_asset_id,
                'flight_session_id' => $media->flight_session_id,
                'file_name' => $media->file_name,
                'storage_key' => $media->storage_key,
                'quality_status' => $media->quality_status,
                'processing_status' => $media->processing_status,
            ];

            // DI-002: cascade soft-deletion to detections sourced from this media so no orphans remain.
            $deletedDetectionsCount = TreeObservation::query()
                ->where('source_media_id', $media->media_asset_id)
                ->whereNull('deleted_at')
                ->delete();

            $media->delete();

            $this->auditLogger->record(
                action: 'media.delete',
                tableName: 'media_assets',
                recordId: $media->media_asset_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $media->deleted_at,
                    'deleted_detections_count' => $deletedDetectionsCount,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
