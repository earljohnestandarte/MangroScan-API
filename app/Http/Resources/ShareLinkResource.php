<?php

namespace App\Http\Resources;

use App\Models\ShareLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ShareLink
 */
class ShareLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'share_link_id' => $this->share_link_id,
            'mission_id' => $this->mission_id,
            'mission_name' => $this->mission?->mission_title,
            'token' => $this->token,
            'title' => $this->title,
            'description' => $this->description,
            'expires_at' => $this->expires_at?->toISOString(),
            'is_active' => $this->is_active,
            'access_count' => $this->access_count,
            'last_accessed_at' => $this->last_accessed_at?->toISOString(),
            'created_by' => $this->created_by,
            'creator_name' => $this->creator
                ? ($this->creator->trashed() ? 'Deleted user' : trim("{$this->creator->first_name} {$this->creator->last_name}"))
                : ($this->created_by ? 'Deleted user' : null),
            'share_url' => url("/share/{$this->token}"),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
