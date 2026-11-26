<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EffectiveAccessService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RequirePermission
{
    public function __construct(
        private readonly EffectiveAccessService $effectiveAccess,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if ($user instanceof User
            && in_array(
                $permission,
                $this->effectiveAccess->rolesAndPermissions($user)['permissions'],
                true,
            )) {
            return $next($request);
        }

        try {
            $this->auditLogger->record(
                action: 'access.denied',
                tableName: 'permissions',
                recordId: $user instanceof User ? $user->user_id : null,
                userId: $user instanceof User ? $user->user_id : null,
                oldValues: null,
                newValues: [
                    'required_permission' => $permission,
                    'method' => $request->method(),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'outcome' => 'denied',
                ],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );
        } catch (Throwable) {
            // Do not mask the 403 response if audit persistence fails.
        }

        return new JsonResponse([
            'error' => [
                'code' => 'FORBIDDEN',
                'message' => 'You do not have permission to perform this action.',
                'details' => [
                    'required_permission' => $permission,
                ],
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 403);
    }
}
