<?php

namespace App\Http\Requests\Ai;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;

class AiModelUpdateRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'model_name' => ['sometimes', 'required', 'string', 'max:150'],
            'model_type' => ['sometimes', 'required', 'string', 'in:tree_detector,species_classifier,height_estimator,age_estimator'],
            'framework' => ['sometimes', 'nullable', 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => $this->sanitizeRichText($this->input('description'))]);
        }
        if (is_string($this->input('model_name'))) {
            $this->merge(['model_name' => trim($this->input('model_name'))]);
        }
        if (is_string($this->input('framework'))) {
            $this->merge(['framework' => trim($this->input('framework'))]);
        }
    }
}
