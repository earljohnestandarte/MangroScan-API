<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrganizationRequestStoreRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Step 1: Organization & Institutional Profile
            'organization_name'        => ['required', 'string', 'max:160'],
            'organization_type'        => ['required', 'string', 'max:80'],
            'contact_name'             => ['required', 'string', 'max:160'],
            'contact_email'            => ['required', 'email', 'max:255'],
            'contact_phone'            => ['nullable', 'string', 'max:50'],
            'address'                  => ['nullable', 'string', 'max:1000'],
            'website_url'              => ['nullable', 'url', 'max:500'],
            'institutional_background' => ['nullable', 'string', 'max:20000'],

            // Step 2: Survey Intent & Land Access
            'justification'             => ['nullable', 'string', 'max:20000'],
            'registration_reason'       => ['nullable', 'string', 'max:20000'],
            'land_access_type'          => ['nullable', 'string', 'max:80'],
            'target_site_area_hectares' => ['nullable', 'numeric', 'min:0.01', 'max:999999'],
            'intended_survey_frequency' => ['nullable', 'string', 'max:80'],
            'target_coastal_region'     => ['nullable', 'string', 'max:255'],

            // Step 3: Personnel
            'personnel'                    => ['nullable', 'array'],
            'personnel.*.role'             => ['required_with:personnel', 'string', Rule::in(['environmental_specialist', 'researcher', 'drone_operator'])],
            'personnel.*.name'             => ['required_with:personnel', 'string', 'max:160'],
            'personnel.*.email'            => [
                'required_with:personnel',
                'email',
                'max:150',
                'distinct',
                Rule::unique('users', 'email'),
            ],

            // Step 4: Compliance
            'caap_compliance_acknowledged' => ['nullable', 'boolean'],
            'data_sharing_agreed'          => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['institutional_background', 'justification', 'registration_reason'] as $field) {
            if ($this->has($field)) {
                $val = $this->input($field);
                $normalized[$field] = is_string($val) ? $this->sanitizeRichText($val) : null;
            }
        }

        if ($this->has('address') && is_string($this->input('address'))) {
            $addr = trim($this->input('address'));
            $normalized['address'] = $addr === '' ? null : $addr;
        }

        if (is_array($this->input('personnel'))) {
            $normalized['personnel'] = array_map(static function ($entry) {
                if (! is_array($entry)) {
                    return $entry;
                }
                if (isset($entry['role']) && is_string($entry['role'])) {
                    $entry['role'] = trim($entry['role']);
                }
                if (isset($entry['name']) && is_string($entry['name'])) {
                    $entry['name'] = trim($entry['name']);
                }
                if (isset($entry['email']) && is_string($entry['email'])) {
                    $entry['email'] = Str::lower(trim($entry['email']));
                }

                return $entry;
            }, $this->input('personnel'));
        }

        if (!empty($normalized)) {
            $this->merge($normalized);
        }
    }
}
