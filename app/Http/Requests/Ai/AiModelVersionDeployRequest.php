<?php

namespace App\Http\Requests\Ai;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;

class AiModelVersionDeployRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['release_notes' => ['sometimes', 'nullable', 'string', 'max:20000']];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('release_notes'))) {
            $this->merge(['release_notes' => $this->sanitizeRichText($this->input('release_notes'))]);
        }
    }
}
