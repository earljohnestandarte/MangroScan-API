<?php

namespace App\Http\Requests\Validation;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;

class ValidationSessionCompleteRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['notes' => ['required', 'string', 'max:20000']];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('notes'))) {
            $this->merge(['notes' => $this->sanitizeRichText($this->input('notes'))]);
        }
    }
}
