<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MediaLocationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'capture_location' => ['required', 'array'],
            'capture_location.type' => ['required', 'string', 'in:Point'],
            'capture_location.coordinates' => ['required', 'array', 'size:2'],
            'capture_location.coordinates.0' => ['required', 'numeric', 'between:-180,180'],
            'capture_location.coordinates.1' => ['required', 'numeric', 'between:-90,90'],
            'location_source' => ['sometimes', 'string', Rule::in(['manual', 'exif', 'srt'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'capture_location.coordinates.0.between' => 'Invalid GPS coordinates.',
            'capture_location.coordinates.1.between' => 'Invalid GPS coordinates.',
        ];
    }
}
