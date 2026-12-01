<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly EffectiveAccessService $effectiveAccess,
        private readonly RefreshTokenService $refreshTokens,
    ) {}

    /**
     * @return array{user: array<string, string>, access_token: string, expires_at: string, refresh_token: string, roles: list<string>, permissions: list<string>}|null
     */
    public function attempt(
        string $email,
        string $password,
        ?string $deviceName,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): ?array {
        $result = $this->attemptDetailed($email, $password, $deviceName, $ipAddress, $userAgent, $requestId);

        return $result['status'] === 'ok' ? $result['data'] : null;
    }

    /**
     * @return array{
     *     status: 'ok'|'invalid'|'deactivated'|'pending_approval'|'rejected',
     *     data?: array{user: array<string, string>, access_token: string, expires_at: string, refresh_token: string, roles: list<string>, permissions: list<string>},
     *     code?: string,
     *     message?: string
     * }
     */
    public function attemptDetailed(
        string $email,
        string $password,
        ?string $deviceName,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): array {
        $normalizedEmail = Str::lower(trim($email));

        $user = User::query()
            ->with(['organization', 'roles.permissions'])
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if ($user === null) {
            Hash::make($password);

            $registration = UserRegistrationRequest::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->orderByDesc('created_at')
                ->first();

            if ($registration !== null && Hash::check($password, (string) $registration->password)) {
                $this->auditLogger->record(
                    action: 'auth.failed',
                    tableName: 'user_registration_requests',
                    recordId: $registration->registration_id,
                    userId: null,
                    oldValues: null,
                    newValues: [
                        'email_hash' => hash('sha256', $normalizedEmail),
                        'registration_status' => $registration->status,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    requestId: $requestId,
                );

                if ($registration->status === 'pending') {
                    return [
                        'status' => 'pending_approval',
                        'code' => 'REGISTRATION_PENDING',
                        'message' => 'Your registration request is awaiting administrator approval.',
                    ];
                }

                if ($registration->status === 'rejected') {
                    return [
                        'status' => 'rejected',
                        'code' => 'REGISTRATION_REJECTED',
                        'message' => $registration->rejection_reason
                            ? 'Your registration request was declined: '.$registration->rejection_reason
                            : 'Your registration request was declined by an administrator.',
                    ];
                }
            }
        }

        if ($user !== null
            && ! $user->isActive()
            && $user->organization?->status === 'active'
            && Hash::check($password, $user->password)) {
            $this->auditLogger->record(
                action: 'auth.failed',
                tableName: 'users',
                recordId: $user->user_id,
                userId: null,
                oldValues: null,
                newValues: [
                    'email_hash' => hash('sha256', $normalizedEmail),
                    'reason' => 'deactivated',
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            return [
                'status' => 'deactivated',
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'Account is deactivated.',
            ];
        }

        if ($user === null
            || ! $user->isActive()
            || $user->organization?->status !== 'active'
            || ! Hash::check($password, $user->password)) {
            $this->auditLogger->record(
                action: 'auth.failed',
                tableName: 'users',
                recordId: $user?->user_id,
                userId: null,
                oldValues: null,
                newValues: ['email_hash' => hash('sha256', $normalizedEmail)],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            return [
                'status' => 'invalid',
                'code' => 'INVALID_CREDENTIALS',
                'message' => 'The provided credentials are invalid.',
            ];
        }

        $data = DB::transaction(function () use ($user, $deviceName, $ipAddress, $userAgent, $requestId): array {
            $nowUtc = Carbon::now('UTC');
            $expiresAt = $nowUtc->copy()->addMinutes(max(
                1,
                (int) config('mangroscan.auth.access_token_ttl_minutes'),
            ));
            $issuedToken = $user->createToken(
                $deviceName ?: 'MangroScan client',
                ['*'],
                $expiresAt,
            );
            $refreshToken = $this->refreshTokens->issue($user->user_id);

            DB::table('users')
                ->where('user_id', $user->user_id)
                ->update(['last_login_at' => $nowUtc->toIso8601String()]);

            $this->auditLogger->record(
                action: 'auth.login',
                tableName: 'users',
                recordId: $user->user_id,
                userId: $user->user_id,
                oldValues: null,
                newValues: ['device_name' => $deviceName ?: 'MangroScan client'],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            $access = $this->effectiveAccess->rolesAndPermissions($user);

            return [
                'user' => [
                    'user_id' => $user->user_id,
                    'organization_id' => $user->organization_id,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'email' => $user->email,
                ],
                'access_token' => $issuedToken->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(),
                'refresh_token' => $refreshToken,
                ...$access,
            ];
        });

        return [
            'status' => 'ok',
            'data' => $data,
        ];
    }
}
