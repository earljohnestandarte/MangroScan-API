<?php

namespace App\Http\Requests\Battery;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatteryUpdateRequest extends FormRequest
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
        $batteryId = (string) $this->route('battery');
        $isPut = $this->isMethod('PUT');

        return [
            'battery_code' => [
                $isPut ? 'required' : 'sometimes',
                'string',
                'max:100',
                Rule::unique('batteries', 'battery_code')->ignore($batteryId, 'battery_id'),
            ],
            'battery_type' => [
                $isPut ? 'required' : 'sometimes',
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
