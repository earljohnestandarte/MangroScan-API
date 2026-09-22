<?php

namespace App\Http\Requests\Mission;

use App\Http\Requests\Concerns\SanitizesRichTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MissionApprovalRequest extends FormRequest
{
    use SanitizesRichTextInput;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $v = [];
        if (is_string($this->input('decision'))) {
            $v['decision'] = Str::lower(trim($this->input('decision')));
        }
        if (is_string($this->input('notes'))) {
            $v['notes'] = $this->sanitizeRichText($this->input('notes'));
        }
        $this->merge($v);
    }
}
