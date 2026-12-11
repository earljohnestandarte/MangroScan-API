<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'organization_id' => [
                'required',
                'uuid',
                Rule::exists('organizations', 'organization_id')->where('status', 'active')->whereNull('deleted_at'),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'department' => ['required', 'string', 'max:120'],
            'role_code' => ['required', 'string', 'in:researcher,environmental_specialist,drone_operator'],
            'position_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organization_id.required' => 'This field is required.',
            'organization_id.exists' => 'Select an active organization.',
            'first_name.required' => 'This field is required.',
            'last_name.required' => 'This field is required.',
            'username.required' => 'This field is required.',
            'username.regex' => 'Username may only contain letters, numbers, dots, underscores, and hyphens.',
            'email.required' => 'This field is required.',
            'email.email' => 'Invalid email address.',
            'department.required' => 'This field is required.',
            'role_code.required' => 'This field is required.',
            'role_code.in' => 'Invalid role.',
            'password.required' => 'This field is required.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['first_name', 'middle_name', 'last_name', 'username', 'department', 'position_title', 'role_code'] as $key) {
            if (is_string($this->input($key))) {
                $normalized[$key] = trim($this->input($key));
            }
        }

        if (is_string($this->input('email'))) {
            $normalized['email'] = Str::lower(trim($this->input('email')));
        }

        $this->merge($normalized);
    }
}
