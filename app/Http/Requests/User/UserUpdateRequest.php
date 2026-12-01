<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UserUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'position_title' => ['sometimes', 'nullable', 'string', 'max:100'],
            'department' => ['sometimes', 'required', 'string', 'max:120'],
            'avatar_path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:150'],
            'password' => [
                'sometimes',
                'nullable',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
            'roles' => ['sometimes', 'required', 'array', 'min:1', 'max:20'],
            'roles.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'first_name.required' => 'This field is required.',
            'last_name.required' => 'This field is required.',
            'username.required' => 'This field is required.',
            'department.required' => 'This field is required.',
            'email.required' => 'This field is required.',
            'email.email' => 'Invalid email address.',
            'roles.required' => 'This field is required.',
            'roles.min' => 'This field is required.',
            'roles.*.uuid' => 'Invalid role.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_intersect(array_keys($this->rules()), array_keys($this->all())) === []) {
                $validator->errors()->add('request', 'At least one profile field is required.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['first_name', 'middle_name', 'last_name', 'username', 'position_title', 'department', 'avatar_path', 'email'] as $key) {
            if (is_string($this->input($key))) {
                $normalized[$key] = trim($this->input($key));
            } elseif ($this->has($key) && $this->input($key) === null) {
                $normalized[$key] = null;
            }
        }

        if (isset($normalized['email'])) {
            $normalized['email'] = Str::lower($normalized['email']);
        }

        $this->merge($normalized);
    }
}
