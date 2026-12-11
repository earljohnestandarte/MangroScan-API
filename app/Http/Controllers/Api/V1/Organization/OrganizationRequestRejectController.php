<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Exceptions\WorkflowConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Concerns\SanitizesRichTextInput;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\OrganizationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationRequestRejectController extends Controller
{
    use SanitizesRichTextInput;

    public function __invoke(Request $request, string $id): JsonResponse
    {
        /** @var OrganizationRequest $organizationRequest */
        $organizationRequest = OrganizationRequest::findOrFail($id);

        if ($organizationRequest->status !== 'pending') {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_STATUS',
                    'message' => 'Only pending organization requests can be rejected.',
                ],
            ], 422);
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:20000'],
        ]);

        $rawReason = $validated['rejection_reason'] ?? null;
        $sanitizedReason = is_string($rawReason) ? $this->sanitizeRichText($rawReason) : null;

        $updated = OrganizationRequest::query()->whereKey($id)->where('status', 'pending')->update([
            'status' => 'rejected',
            'rejection_reason' => $sanitizedReason,
            'reviewed_by' => $request->user()?->user_id,
            'reviewed_at' => now(),
        ]);
        if ($updated === 0) {
            throw new WorkflowConflictException('This organization application has already been reviewed.');
        }
        $organizationRequest->refresh();

        return response()->json([
            'data' => (new OrganizationRequestResource($organizationRequest))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
