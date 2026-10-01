<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteReplaceRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $siteId = (string) $this->route('site');

        return [
            'site_name' => ['required', 'string', 'max:150'],
            'site_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('survey_sites', 'site_code')->ignore($siteId, 'site_id'),
            ],
            'description' => ['sometimes', 'nullable', 'string'],
            'province' => ['required', 'string', 'max:100'],
            'city_municipality' => ['required', 'string', 'max:100'],
            'barangay' => ['sometimes', 'nullable', 'string', 'max:100'],
            'center_point' => ['sometimes', 'nullable', 'array'],
            'center_point.type' => ['required_with:center_point', 'string', Rule::in(['Point'])],
            'center_point.coordinates' => ['required_with:center_point', 'array', 'size:2'],
            'center_point.coordinates.0' => [
                'required_with:center_point',
                'numeric',
                'between:-180,180',
            ],
            'center_point.coordinates.1' => [
                'required_with:center_point',
                'numeric',
                'between:-90,90',
            ],
            'area_hectares' => [
                'sometimes',
                'nullable',
                'numeric',
                'decimal:0,4',
                'between:0,99999999.9999',
            ],
            'environment_type' => [
                'required',
                'string',
                Rule::in(['coastal', 'riverine', 'estuarine']),
            ],
            'access_notes' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive', 'archived'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'site_name' => is_string($this->input('site_name')) ? trim($this->input('site_name')) : $this->input('site_name'),
            'site_code' => is_string($this->input('site_code')) ? trim($this->input('site_code')) : $this->input('site_code'),
            'province' => is_string($this->input('province')) ? trim($this->input('province')) : $this->input('province'),
            'city_municipality' => is_string($this->input('city_municipality')) ? trim($this->input('city_municipality')) : $this->input('city_municipality'),
            'barangay' => is_string($this->input('barangay')) ? trim($this->input('barangay')) : $this->input('barangay'),
            'description' => $this->sanitizeRichText($this->input('description')),
            'access_notes' => $this->sanitizeRichText($this->input('access_notes')),
        ]);
    }
}
