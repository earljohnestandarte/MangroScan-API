<?php

namespace App\Http\Resources;

use App\Models\OrganizationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrganizationRequest
 */
class OrganizationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'request_id'                   => $this->request_id,
            'organization_name'            => $this->organization_name,
            'organization_type'            => $this->organization_type,
            'contact_name'                 => $this->contact_name,
            'contact_email'                => $this->contact_email,
            'contact_phone'                => $this->contact_phone,
            'address'                      => $this->address,
            'website_url'                  => $this->website_url,
            'institutional_background'     => $this->institutional_background,
            'justification'                => $this->justification,
            'registration_reason'          => $this->registration_reason,
            'land_access_type'             => $this->land_access_type,
            'target_site_area_hectares'    => $this->target_site_area_hectares,
            'intended_survey_frequency'    => $this->intended_survey_frequency,
            'target_coastal_region'        => $this->target_coastal_region,
            'personnel'                    => $this->personnel,
            'caap_compliance_acknowledged' => $this->caap_compliance_acknowledged,
            'data_sharing_agreed'          => $this->data_sharing_agreed,
            'status'                       => $this->status,
            'rejection_reason'             => $this->rejection_reason,
            'reviewed_by'                  => $this->reviewed_by,
            'reviewed_at'                  => $this->reviewed_at?->toISOString(),
            'created_organization_id'      => $this->created_organization_id,
            'created_at'                   => $this->created_at?->toISOString(),
            'updated_at'                   => $this->updated_at?->toISOString(),
        ];
    }
}
