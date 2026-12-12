<?php

namespace App\Http\Requests\Species;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class SpeciesWriteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scientific_name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'max:150'],
            'common_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'local_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'typical_growth_rate_cm_per_year' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0,999999.99'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('scientific_name'))) {
            $this->merge(['scientific_name' => Str::squish($this->input('scientific_name'))]);
        }
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim(strip_tags($this->input('description')))]);
        }
    }
}
