<?php

namespace App\Http\Requests\Species;

use Illuminate\Foundation\Http\FormRequest;

class SpeciesPhotoRequest extends FormRequest
{
    public function rules(): array
    {
        $creation = $this->route('photo') === null;
        $mode = $creation || $this->hasFile('image') ? 'required' : 'sometimes';

        return [
            'image' => [$creation ? 'required' : 'sometimes', 'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240', 'dimensions:min_width=32,min_height=32,max_width=8000,max_height=8000'],
            'description' => [$mode, 'required', 'string', 'max:400'],
            'structure' => [$mode, 'required', 'in:whole-tree,leaves,roots,bark,flowers,fruit,propagules,other'],
            'photographer' => [$mode, 'required', 'string', 'max:200'],
            'copyright_holder' => [$mode, 'required', 'string', 'max:200'],
            'source_url' => [$mode, 'required', 'url:https,http', 'max:1600'],
            'license' => [$mode, 'required', 'in:CC0,PDM,CC BY,CC BY-SA'],
            'license_url' => [$mode, 'required', 'url:https', 'max:400'],
            'attribution' => [$mode, 'required', 'string', 'max:500'],
            'accessed_on' => [$mode, 'required', 'date_format:Y-m-d'],
            'is_cover' => ['sometimes', 'boolean'],
        ];
    }
}
