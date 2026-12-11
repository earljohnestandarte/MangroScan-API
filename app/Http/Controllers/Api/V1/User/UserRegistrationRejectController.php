<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Exceptions\WorkflowConflictException;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserRegistrationResource;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EffectiveAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserRegistrationRejectController extends Controller
{
    public function __invoke(
        Request $request,
        string $registration,
        EffectiveAccessService $effectiveAccess,
        AuditLogger $auditLogger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];
        $canCrossOrg = in_array('organizations.manage', $permissions, true);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $record = DB::transaction(function () use ($request, $registration, $actor, $canCrossOrg, $validated, $auditLogger): UserRegistrationRequest {
            $req = UserRegistrationRequest::query()
                ->lockForUpdate()
                ->findOrFail($registration);

            if (! $canCrossOrg && $req->organization_id !== $actor->organization_id) {
                abort(404);
            }

            $reason = trim($validated['rejection_reason']);
            if ($req->status === 'rejected' && $req->rejection_reason === $reason) {
                return $req->load(['organization', 'reviewer']);
            }
            if ($req->status !== 'pending') {
                throw new WorkflowConflictException(
                    'Only pending user registrations can be rejected.',
                    ['status' => $req->status],
                );
            }


            $req->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by' => $actor->user_id,
                'reviewed_at' => now('UTC'),
            ]);

            $auditLogger->record(
                action: 'user.registration.reject',
                tableName: 'user_registration_requests',
                recordId: $req->registration_id,
                userId: $actor->user_id,
                oldValues: ['status' => 'pending'],
                newValues: [
                    'status' => 'rejected',
                    'rejection_reason' => $reason,
                ],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );

            return $req->refresh()->load(['organization', 'reviewer']);
        });

        return response()->json([
            'data' => (new UserRegistrationResource($record))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
