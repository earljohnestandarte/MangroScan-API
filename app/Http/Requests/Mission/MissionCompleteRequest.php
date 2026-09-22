<?php

namespace App\Http\Requests\Mission;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;

class MissionCompleteRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ended_at' => ['sometimes', 'nullable', 'date'],
            'completion_notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('completion_notes'))) {
            $this->merge(['completion_notes' => $this->sanitizeRichText($this->input('completion_notes'))]);
        }
    }
}
