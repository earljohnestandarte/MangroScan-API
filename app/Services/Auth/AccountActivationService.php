<?php

namespace App\Services\Auth;

use App\Exceptions\WorkflowConflictException;
use App\Models\User;
use App\Notifications\OrganizationMemberActivationNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Passwords\TokenRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AccountActivationService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function issueAndSend(
        User $user,
        string $organizationName,
        string $roleLabel,
        ?string $actorUserId,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): void {
        $repository = $this->onboardingRepository();
        $token = $repository->create($user);

        $this->auditLogger->record(
            action: 'auth.account.activation.sent',
            tableName: 'users',
            recordId: $user->user_id,
            userId: $actorUserId,
            oldValues: null,
            newValues: [
                'delivery' => 'email',
                'role' => $roleLabel,
            ],
            ipAddress: $ipAddress,
            userAgent: $userAgent,
            requestId: $requestId,
        );

        $user->notify(new OrganizationMemberActivationNotification(
            token: $token,
            organizationName: $organizationName,
            roleLabel: $roleLabel,
        ));
    }

    public function resend(
        User $user,
        User $actor,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): void {
        $user->loadMissing(['organization', 'roles']);

        if ($user->organization?->status !== 'active') {
            throw new WorkflowConflictException(
                'Activation emails can only be sent for active organizations.',
                ['user_id' => $user->user_id],
            );
        }

        if ($user->status === 'active' || $user->email_verified_at !== null) {
            throw new WorkflowConflictException(
                'This account has already been activated.',
                ['user_id' => $user->user_id],
            );
        }

        $repository = $this->onboardingRepository();
        if ($repository->recentlyCreatedToken($user)) {
            throw new WorkflowConflictException(
                'An activation email was sent recently. Please wait before resending.',
                ['user_id' => $user->user_id],
            );
        }

        $roleLabel = $user->position_title
            ?: $user->roles->first()?->role_name
            ?: 'Organization Member';

        DB::transaction(function () use (
            $user,
            $roleLabel,
            $actor,
            $ipAddress,
            $userAgent,
            $requestId,
        ): void {
            $this->issueAndSend(
                user: $user,
                organizationName: $user->organization->organization_name,
                roleLabel: $roleLabel,
                actorUserId: $actor->user_id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );
        });
    }

    public function activate(
        string $email,
        string $token,
        string $password,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): void {
        $normalizedEmail = Str::lower(trim($email));
        $user = User::query()
            ->with('organization')
            ->where('email', $normalizedEmail)
            ->first();

        if ($user === null || $user->deleted_at !== null || $user->organization?->status !== 'active') {
            throw new NotFoundHttpException('No pending account was found for this email address.');
        }

        if ($user->status === 'active' || $user->email_verified_at !== null) {
            throw new WorkflowConflictException(
                'This account is already active. Sign in with your password or request a password reset.',
                ['email' => $user->email],
            );
        }

        $repository = $this->onboardingRepository();

        DB::transaction(function () use (
            $repository,
            $user,
            $token,
            $password,
            $ipAddress,
            $userAgent,
            $requestId,
        ): void {
            DB::table('password_reset_tokens')
                ->where('email', $user->email)
                ->lockForUpdate()
                ->first();

            if (! $repository->exists($user, $token)) {
                throw new BadRequestHttpException('The account activation link is invalid or has expired.');
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'status' => 'active',
                'email_verified_at' => now(),
            ])->save();

            $repository->delete($user);

            $this->auditLogger->record(
                action: 'auth.account.activated',
                tableName: 'users',
                recordId: $user->user_id,
                userId: $user->user_id,
                oldValues: ['status' => 'inactive', 'email_verified_at' => null],
                newValues: ['status' => 'active', 'email_verified' => true],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );
        });
    }

    private function onboardingRepository(): TokenRepositoryInterface
    {
        return Password::broker('onboarding')->getRepository();
    }
}
