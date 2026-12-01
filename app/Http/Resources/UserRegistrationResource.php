<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserRegistrationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reviewer = $this->reviewer;

        return [
            'registration_id' => $this->registration_id,
            'organization_id' => $this->organization_id,
            'organization_name' => $this->organization?->organization_name,
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'username' => $this->username,
            'email' => $this->email,
            'requested_role_code' => $this->requested_role_code,
            'requested_department' => $this->requested_department,
            'position_title' => $this->position_title,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'reviewed_by' => $this->reviewed_by,
            'reviewer_name' => $reviewer
                ? ($reviewer->trashed() ? 'Deleted user' : trim("{$reviewer->first_name} {$reviewer->last_name}"))
                : null,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_user_id' => $this->created_user_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
