<?php

namespace App\Http\Requests\Report;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReportApprovalRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        if (is_string($this->input('decision'))) {
            $normalized['decision'] = Str::lower(trim($this->input('decision')));
        }
        if (is_string($this->input('notes'))) {
            $normalized['notes'] = $this->sanitizeRichText($this->input('notes'));
        }
        $this->merge($normalized);
    }
}
