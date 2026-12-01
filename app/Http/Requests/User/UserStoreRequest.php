<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserStoreRequest extends FormRequest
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
        return [
            'organization_id' => ['required', 'uuid'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'username' => ['sometimes', 'nullable', 'string', 'min:3', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email'),
            ],
            'department' => ['required', 'string', 'max:120'],
            'position_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'password' => [
                'sometimes',
                'nullable',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
            'roles' => ['required', 'array', 'min:1', 'max:20'],
            'roles.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'organization_id.required' => 'This field is required.',
            'first_name.required' => 'This field is required.',
            'last_name.required' => 'This field is required.',
            'email.required' => 'This field is required.',
            'email.email' => 'Invalid email address.',
            'email.unique' => 'Email already registered.',
            'department.required' => 'This field is required.',
            'roles.required' => 'This field is required.',
            'roles.min' => 'This field is required.',
            'roles.*.uuid' => 'Invalid role.',
            'username.regex' => 'Username may only contain letters, numbers, dots, underscores, and hyphens.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['first_name', 'middle_name', 'last_name', 'position_title', 'department', 'username'] as $key) {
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
