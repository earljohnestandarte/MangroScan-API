<?php

namespace App\Http\Requests\Battery;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatteryStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'battery_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('batteries', 'battery_code'),
            ],
            'battery_type' => [
                'required',
                'string',
                Rule::in(['lipo', 'li-ion', 'nimh']),
            ],
            'capacity_mah' => [
                'sometimes',
                'nullable',
                'numeric',
                'decimal:0,2',
                'between:0,999999.99',
            ],
            'voltage' => [
                'sometimes',
                'nullable',
                'numeric',
                'decimal:0,2',
                'between:0,999.99',
            ],
            'status' => [
                'sometimes',
                'string',
                Rule::in(['available', 'in_use', 'charging', 'maintenance', 'retired']),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('battery_code'))) {
            $this->merge([
                'battery_code' => trim($this->input('battery_code')),
            ]);
        }
        if (is_string($this->input('battery_type'))) {
            $this->merge([
                'battery_type' => strtolower(trim($this->input('battery_type'))),
            ]);
        }
        if (is_string($this->input('status'))) {
            $this->merge([
                'status' => strtolower(trim($this->input('status'))),
            ]);
        }
    }
}
