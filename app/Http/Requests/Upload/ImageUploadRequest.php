<?php

namespace App\Http\Requests\Upload;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ImageUploadRequest extends FormRequest
{
    private const DANGEROUS_EXTENSIONS = [
        'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'ps1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'sh', 'php', 'phtml', 'phar',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'file',
                'mimes:jpeg,jpg,png,webp',
                'max:10240', // 10MB
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }
                    $original = $value->getClientOriginalName();
                    $segments = array_map('strtolower', explode('.', $original));
                    if (count($segments) > 2) {
                        foreach (array_slice($segments, 1) as $segmentExt) {
                            if (in_array($segmentExt, self::DANGEROUS_EXTENSIONS, true)) {
                                $fail('Unsupported file type or dangerous extension.');

                                return;
                            }
                        }
                    }
                    $realPath = $value->getRealPath();
                    if (is_string($realPath) && is_file($realPath)) {
                        $rawSize = @filesize($realPath);
                        if ($rawSize !== false && $rawSize > 0) {
                            $sample = @file_get_contents($realPath, false, null, 0, 16 * 1024 * 1024);
                            if ($sample === false || $sample === '') {
                                $fail('The image could not be read.');

                                return;
                            }
                            if (str_starts_with($sample, 'MZ')
                                || str_starts_with($sample, "\x7FELF")
                                || str_starts_with($sample, '%PDF-')) {
                                $fail('The image could not be read.');

                                return;
                            }
                            $info = @getimagesizefromstring($sample);
                            if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
                                $fail('The image could not be read.');
                            }
                        }
                    }
                },
            ],
            'type' => [
                'sometimes',
                'string',
                Rule::in(['drone', 'profile', 'avatar', 'user']),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'image.max' => 'File exceeds the maximum size of 10 MB.',
            'image.mimes' => 'Unsupported file type. Allowed: jpg, jpeg, png, webp.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        try {
            $user = $this->user();
            $file = $this->file('image');
            app(AuditLogger::class)->record(
                action: 'media.upload.failed',
                tableName: 'media_assets',
                recordId: null,
                userId: $user instanceof User ? $user->user_id : null,
                oldValues: null,
                newValues: [
                    'outcome' => 'failed',
                    'file_name' => $file instanceof UploadedFile ? Str::limit($file->getClientOriginalName(), 200, '') : null,
                    'reason' => $validator->errors()->first() ?: 'Upload rejected.',
                ],
                ipAddress: $this->ip(),
                userAgent: $this->userAgent(),
                requestId: $this->attributes->get('request_id'),
            );
        } catch (Throwable) {
            // Do not mask validation response if audit persistence fails.
        }

        parent::failedValidation($validator);
    }
}
