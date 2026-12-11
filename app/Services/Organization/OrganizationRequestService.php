<?php

namespace App\Services\Organization;

use App\Exceptions\WorkflowConflictException;
use App\Models\Organization;
use App\Models\OrganizationRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AccountActivationService;
use Database\Seeders\RbacSeedData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganizationRequestService
{
    private const ROLE_POSITION_TITLES = [
        'environmental_specialist' => 'Environmental Specialist',
        'researcher' => 'Researcher',
        'drone_operator' => 'Drone Operator',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly AccountActivationService $accountActivation,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function submit(array $attributes): OrganizationRequest
    {
        return DB::transaction(function () use ($attributes): OrganizationRequest {
            $name = Str::lower(trim((string) $attributes['organization_name']));
            $this->lockName($name);

            if ($this->organizationExists($name) || OrganizationRequest::query()
                ->where('status', 'pending')
                ->whereRaw('LOWER(TRIM(organization_name)) = ?', [$name])
                ->exists()) {
                throw new WorkflowConflictException('An organization or pending application already uses this name. Contact your institution or the administrator for help.');
            }

            return OrganizationRequest::query()->create($attributes);
        });
    }

    /**
     * @return array{
     *     request: OrganizationRequest,
     *     provisioned_users: list<array{user_id: string, email: string, name: string, role: string, status: string}>
     * }
     */
    public function approve(
        OrganizationRequest $organizationRequest,
        ?User $actor,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): array {
        if ($organizationRequest->status !== 'pending') {
            throw new WorkflowConflictException(
                'Only pending organization requests can be approved.',
                ['status' => $organizationRequest->status],
            );
        }

        /** @var array{organization: Organization, users: list<array{user: User, role_label: string, role_code: string}>} $provisioned */
        $provisioned = DB::transaction(function () use (
            $organizationRequest,
            $actor,
            $ipAddress,
            $userAgent,
            $requestId,
        ): array {
            $normalizedName = Str::lower(trim($organizationRequest->organization_name));
            $this->lockName($normalizedName);
            $organizationRequest = OrganizationRequest::query()->lockForUpdate()->findOrFail($organizationRequest->request_id);

            if ($organizationRequest->status !== 'pending') {
                throw new WorkflowConflictException('This organization application has already been reviewed.');
            }
            if ($this->organizationExists($normalizedName)) {
                throw new WorkflowConflictException(
                    'An organization with this name already exists.',
                    ['organization_name' => $organizationRequest->organization_name],
                );
            }

            $personnel = $this->normalizePersonnel($organizationRequest->personnel);
            $this->validatePersonnelEmails($personnel);

            $organization = Organization::query()->create([
                'organization_name' => $organizationRequest->organization_name,
                'organization_type' => $organizationRequest->organization_type,
                'contact_email' => $organizationRequest->contact_email,
                'contact_number' => $organizationRequest->contact_phone,
                'address' => $organizationRequest->address,
                'status' => 'active',
            ]);

            if ($actor !== null) {
                $this->auditLogger->record(
                    action: 'organization.create',
                    tableName: 'organizations',
                    recordId: $organization->organization_id,
                    userId: $actor->user_id,
                    oldValues: null,
                    newValues: [
                        'organization_id' => $organization->organization_id,
                        'organization_name' => $organization->organization_name,
                        'organization_type' => $organization->organization_type,
                        'contact_email' => $organization->contact_email,
                        'status' => $organization->status,
                        'source_request_id' => $organizationRequest->request_id,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    requestId: $requestId,
                );
            }

            $createdUsers = [];
            $rolesByCode = [];

            foreach ($personnel as $member) {
                $roleCode = $member['role'];
                $rolesByCode[$roleCode] ??= $this->resolveOrganizationRole($organization, $roleCode);
                $role = $rolesByCode[$roleCode];
                $roleLabel = self::ROLE_POSITION_TITLES[$roleCode] ?? $role->role_name;

                [$firstName, $lastName] = $this->splitFullName($member['name']);

                $user = User::query()->create([
                    'organization_id' => $organization->organization_id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'position_title' => $roleLabel,
                    'email' => $member['email'],
                    'password' => Str::password(64),
                    'status' => 'inactive',
                ]);
                $user->roles()->sync([$role->role_id]);

                if ($actor !== null) {
                    $this->auditLogger->record(
                        action: 'user.create',
                        tableName: 'users',
                        recordId: $user->user_id,
                        userId: $actor->user_id,
                        oldValues: null,
                        newValues: [
                            'organization_id' => $organization->organization_id,
                            'first_name' => $user->first_name,
                            'last_name' => $user->last_name,
                            'position_title' => $user->position_title,
                            'email' => $user->email,
                            'status' => $user->status,
                            'activation_pending' => true,
                        ],
                        ipAddress: $ipAddress,
                        userAgent: $userAgent,
                        requestId: $requestId,
                    );
                    $this->auditLogger->record(
                        action: 'role.assign',
                        tableName: 'user_roles',
                        recordId: $user->user_id,
                        userId: $actor->user_id,
                        oldValues: null,
                        newValues: ['role_ids' => [$role->role_id]],
                        ipAddress: $ipAddress,
                        userAgent: $userAgent,
                        requestId: $requestId,
                    );
                }

                $createdUsers[] = [
                    'user' => $user->refresh(),
                    'role_label' => $roleLabel,
                    'role_code' => $roleCode,
                ];
            }

            $organizationRequest->update([
                'status' => 'approved',
                'reviewed_by' => $actor?->user_id,
                'reviewed_at' => now(),
                'created_organization_id' => $organization->organization_id,
            ]);

            return [
                'organization' => $organization,
                'users' => $createdUsers,
            ];
        });

        $summaries = [];

        foreach ($provisioned['users'] as $entry) {
            /** @var User $user */
            $user = $entry['user'];
            $this->accountActivation->issueAndSend(
                user: $user,
                organizationName: $provisioned['organization']->organization_name,
                roleLabel: $entry['role_label'],
                actorUserId: $actor?->user_id,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            $summaries[] = [
                'user_id' => $user->user_id,
                'email' => $user->email,
                'name' => trim($user->first_name.' '.$user->last_name),
                'role' => $entry['role_code'],
                'status' => 'pending_activation',
            ];
        }

        return [
            'request' => $organizationRequest->refresh(),
            'provisioned_users' => $summaries,
        ];
    }

    /**
     * @param  mixed  $rawPersonnel
     * @return list<array{role: string, name: string, email: string}>
     */
    private function normalizePersonnel(mixed $rawPersonnel): array
    {
        if (! is_array($rawPersonnel)) {
            return [];
        }

        $normalized = [];
        foreach ($rawPersonnel as $item) {
            if (! is_array($item)) {
                continue;
            }
            $role = trim((string) ($item['role'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));
            $email = Str::lower(trim((string) ($item['email'] ?? '')));

            if ($role === '' || $name === '' || $email === '') {
                continue;
            }

            $normalized[] = [
                'role' => $role,
                'name' => $name,
                'email' => $email,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{role: string, name: string, email: string}>  $personnel
     */
    private function validatePersonnelEmails(array $personnel): void
    {
        if ($personnel === []) {
            return;
        }

        $emails = array_column($personnel, 'email');
        if (count($emails) !== count(array_unique($emails))) {
            throw ValidationException::withMessages([
                'personnel' => ['Each designated personnel member must use a unique email address.'],
            ]);
        }

        $existingEmails = User::withTrashed()
            ->whereIn('email', $emails)
            ->pluck('email')
            ->all();

        if ($existingEmails !== []) {
            throw ValidationException::withMessages([
                'personnel' => [
                    'One or more designated staff emails are already registered: '.implode(', ', $existingEmails).'.',
                ],
            ]);
        }
    }

    private function resolveOrganizationRole(Organization $organization, string $roleCode): Role
    {
        $existingTenantRole = Role::query()
            ->where('organization_id', $organization->organization_id)
            ->where('role_code', $roleCode)
            ->first();

        if ($existingTenantRole !== null) {
            return $existingTenantRole;
        }

        $globalRole = Role::query()
            ->whereNull('organization_id')
            ->where('role_code', $roleCode)
            ->first();

        if ($globalRole !== null) {
            return $globalRole;
        }

        $definition = RbacSeedData::ROLES[$roleCode] ?? null;
        $role = Role::query()->create([
            'organization_id' => $organization->organization_id,
            'role_name' => $definition['name'] ?? Str::headline($roleCode),
            'role_code' => $roleCode,
            'description' => $definition['description'] ?? null,
            'is_system_role' => true,
        ]);

        $templateRole = Role::query()
            ->with('permissions')
            ->where('role_code', $roleCode)
            ->where('role_id', '!=', $role->role_id)
            ->first();

        if ($templateRole !== null && $templateRole->permissions->isNotEmpty()) {
            $role->permissions()->sync($templateRole->permissions->pluck('permission_id')->all());

            return $role;
        }

        $permissionCodes = RbacSeedData::ROLE_PERMISSIONS[$roleCode] ?? [];
        if ($permissionCodes !== []) {
            $permissionIds = [];
            foreach ($permissionCodes as $code) {
                $permission = Permission::query()->firstOrCreate(
                    ['permission_code' => $code],
                    [
                        'permission_name' => RbacSeedData::PERMISSIONS[$code] ?? Str::headline($code),
                        'module' => explode('.', $code)[0] ?? null,
                    ],
                );
                $permissionIds[] = $permission->permission_id;
            }
            $role->permissions()->sync($permissionIds);
        }

        return $role;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitFullName(string $fullName): array
    {
        $cleaned = preg_replace('/\s+/', ' ', trim($fullName)) ?? trim($fullName);
        $parts = explode(' ', $cleaned);

        if (count($parts) === 1) {
            $single = Str::limit($parts[0], 100, '');

            return [$single, $single];
        }

        $last = Str::limit((string) array_pop($parts), 100, '');
        $first = Str::limit(implode(' ', $parts), 100, '');

        return [$first, $last];
    }

    private function lockName(string $normalizedName): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$normalizedName],
            );
        }
    }

    private function organizationExists(string $normalizedName): bool
    {
        return Organization::withTrashed()->whereRaw('LOWER(TRIM(organization_name)) = ?', [$normalizedName])->exists();
    }
}
