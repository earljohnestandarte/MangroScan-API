<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $payload = [
            'user_id' => $this->user_id,
            'organization_id' => $this->organization_id,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'position_title' => $this->position_title,
            'email' => $this->email,
            'is_active' => $this->status === 'active',
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($this->username !== null || $this->department !== null || $request->boolean('include_profile')) {
            $payload['username'] = $this->username;
            $payload['department'] = $this->department;
        }

        if ($request->boolean('include_login')
            || $request->boolean('include_profile')
            || in_array('last_login', explode(',', (string) $request->query('include', '')), true)) {
            $payload['last_login_at'] = $this->last_login_at?->utc()->toIso8601String();
        }

        if ($request->boolean('include_activation')) {
            $payload['email_verified_at'] = $this->email_verified_at?->toIso8601String();
            $payload['activation_pending'] = $this->status === 'inactive' && $this->email_verified_at === null;
        }

        if ($this->avatar_path !== null || $request->has('include_avatar')) {
            $payload['avatar_path'] = $this->avatar_path;
            $payload['avatar_url'] = \App\Services\Upload\ImageUploadService::resolveUrl($this->avatar_path);
        }

        if ($this->relationLoaded('roles')) {
            $payload['roles'] = RoleResource::collection($this->roles)->resolve($request);
        }

        if ($this->relationLoaded('organization')) {
            $payload['organization'] = (new OrganizationResource($this->organization))->resolve($request);
        }

        return $payload;
    }
}
