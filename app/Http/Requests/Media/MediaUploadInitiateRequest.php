<?php

namespace App\Http\Requests\Media;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Media\ImageUploadPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class MediaUploadInitiateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private const MIME_EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/tiff' => ['tif', 'tiff'],
        'image/webp' => ['webp'],
        'video/mp4' => ['mp4'],
        'video/quicktime' => ['mov', 'qt'],
    ];

    private const DANGEROUS_EXTENSIONS = [
        'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'ps1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'sh', 'php', 'phtml', 'phar',
    ];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $imageMimes = ['image/jpeg', 'image/png', 'image/tiff', 'image/webp'];
        $videoMimes = ['video/mp4', 'video/quicktime'];
        $fileType = $this->input('file_type');
        $image = $fileType === 'image';
        $mimeType = is_string($this->input('mime_type')) ? Str::lower(trim($this->input('mime_type'))) : '';

        return [
            'file_name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($mimeType, $image): void {
                if (! is_string($value)) {
                    return;
                }
                if (str_contains($value, '/') || str_contains($value, '\\') || $value === '.' || $value === '..') {
                    $fail('The '.$attribute.' must be a base file name.');

                    return;
                }
                $segments = array_map('strtolower', explode('.', $value));
                if (count($segments) > 2) {
                    foreach (array_slice($segments, 1) as $segmentExt) {
                        if (in_array($segmentExt, self::DANGEROUS_EXTENSIONS, true)) {
                            $fail($image ? ImageUploadPolicy::UNSUPPORTED_TYPE : 'Unsupported file type or dangerous extension.');

                            return;
                        }
                    }
                }
                $extension = strtolower(pathinfo($value, PATHINFO_EXTENSION));
                if (in_array($extension, self::DANGEROUS_EXTENSIONS, true)) {
                    $fail($image ? ImageUploadPolicy::UNSUPPORTED_TYPE : 'Unsupported file type or dangerous extension.');

                    return;
                }
                $allowedForMime = self::MIME_EXTENSIONS[$mimeType] ?? null;
                if ($allowedForMime !== null && ($extension === '' || ! in_array($extension, $allowedForMime, true))) {
                    $fail($image ? ImageUploadPolicy::UNSUPPORTED_TYPE : 'The '.$attribute.' extension must match the declared media type.');
                }
            }],
            'file_type' => ['required', 'string', Rule::in(['image', 'video'])],
            'mime_type' => [
                'required', 'string', 'max:150',
                Rule::in($fileType === 'video' ? $videoMimes : $imageMimes),
            ],
            'file_size_bytes' => [
                'required', 'integer', 'min:1',
                'max:'.($image ? ImageUploadPolicy::maxBytes() : max(1, (int) config('mangroscan.media.max_upload_bytes'))),
            ],
            'checksum_sha256' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9a-f]{64}$/'],
            'capture_location' => ['sometimes', 'nullable', 'array'],
            'capture_location.type' => ['required_with:capture_location', 'string', 'in:Point'],
            'capture_location.coordinates' => ['required_with:capture_location', 'array', 'size:2'],
            'capture_location.coordinates.0' => ['required_with:capture_location', 'numeric', 'between:-180,180'],
            'capture_location.coordinates.1' => ['required_with:capture_location', 'numeric', 'between:-90,90'],
            'captured_at' => ['sometimes', 'nullable', 'date'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['file_name', 'file_type', 'mime_type', 'checksum_sha256'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }
        foreach (['file_type', 'mime_type', 'checksum_sha256'] as $field) {
            if (isset($normalized[$field])) {
                $normalized[$field] = Str::lower($normalized[$field]);
            }
        }
        $this->merge($normalized);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $image = $this->input('file_type') === 'image';

        return [
            'file_size_bytes.min' => 'The selected file is empty.',
            'file_size_bytes.max' => $image
                ? 'File exceeds the maximum size of '.ImageUploadPolicy::maxSizeLabel().'.'
                : 'File exceeds the maximum size limit.',
            'mime_type.in' => $image ? ImageUploadPolicy::UNSUPPORTED_TYPE : 'Unsupported file type.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        try {
            $user = $this->user();
            app(AuditLogger::class)->record(
                action: 'media.upload.failed',
                tableName: 'media_assets',
                recordId: is_string($this->route('flight')) ? $this->route('flight') : null,
                userId: $user instanceof User ? $user->user_id : null,
                oldValues: null,
                newValues: [
                    'outcome' => 'failed',
                    'file_name' => is_string($this->input('file_name')) ? Str::limit($this->input('file_name'), 200, '') : null,
                    'mime_type' => is_string($this->input('mime_type')) ? Str::limit($this->input('mime_type'), 100, '') : null,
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
