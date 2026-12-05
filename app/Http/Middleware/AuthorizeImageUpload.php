<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\EffectiveAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeImageUpload
{
    public function __construct(
        private readonly EffectiveAccessService $effectiveAccess,
        private readonly RequirePermission $permission,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->input('type'), ['profile', 'avatar', 'user'], true)) {
            return $next($request);
        }

        // This older endpoint also stores images of the hardware inventory.
        $actor = $request->user();
        if ($actor instanceof User && in_array('drones.manage', $this->effectiveAccess->rolesAndPermissions($actor)['permissions'], true)) {
            return $next($request);
        }

        return $this->permission->handle($request, $next, 'media.upload');
    }
}
