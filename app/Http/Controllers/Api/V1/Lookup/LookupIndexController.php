<?php

namespace App\Http\Controllers\Api\V1\Lookup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lookup\LookupIndexRequest;
use App\Http\Resources\AiModelResource;
use App\Http\Resources\BatteryResource;
use App\Http\Resources\DroneResource;
use App\Http\Resources\DroneSensorResource;
use App\Http\Resources\SurveySiteResource;
use App\Models\AiModel;
use App\Models\Battery;
use App\Models\Drone;
use App\Models\DroneSensor;
use App\Models\SurveySite;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class LookupIndexController extends Controller
{
    /**
     * Return consolidated lookups for survey planning, hardware, and mission assignment.
     */
    public function __invoke(LookupIndexRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $includes = array_filter(array_map('trim', explode(',', (string) $request->validated('include', ''))));
        $all = empty($includes);

        $data = [];

        if ($all || in_array('sites', $includes, true)) {
            $sites = SurveySite::query()
                ->where('organization_id', $actor->organization_id)
                ->withCenterPointGeoJson()
                ->with([
                    'boundaries' => fn ($q) => $q->withBoundaryGeoJson(),
                    'monitoringPlots' => fn ($q) => $q->withPlotGeoJson(),
                ])
                ->orderBy('site_name')
                ->get();
            $data['sites'] = SurveySiteResource::collection($sites)->resolve($request);
        }

        if ($all || in_array('drones', $includes, true)) {
            $drones = Drone::query()
                ->where('organization_id', $actor->organization_id)
                ->orderBy('drone_name')
                ->get();
            $data['drones'] = DroneResource::collection($drones)->resolve($request);
        }

        if ($all || in_array('sensors', $includes, true)) {
            $sensors = DroneSensor::query()
                ->where('organization_id', $actor->organization_id)
                ->orderBy('sensor_name')
                ->get();
            $data['sensors'] = DroneSensorResource::collection($sensors)->resolve($request);
        }

        if ($all || in_array('batteries', $includes, true)) {
            $batteries = Battery::query()
                ->where('organization_id', $actor->organization_id)
                ->orderBy('battery_code')
                ->get();
            $data['batteries'] = BatteryResource::collection($batteries)->resolve($request);
        }

        if ($all || in_array('ai_models', $includes, true)) {
            $aiModels = AiModel::query()
                ->with(['versions' => fn ($q) => $q->where('is_deployed', true)])
                ->orderBy('model_name')
                ->get();
            $data['ai_models'] = AiModelResource::collection($aiModels)->resolve($request);
        }

        if ($all || in_array('team_candidates', $includes, true) || in_array('candidates', $includes, true)) {
            $users = User::query()
                ->where('organization_id', $actor->organization_id)
                ->where('status', 'active')
                ->with(['roles' => fn ($query) => $query->whereNull('roles.organization_id')->orWhere('roles.organization_id', $actor->organization_id)])
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get();

            $data['team_candidates'] = $users->map(fn (User $user): array => [
                'user_id' => $user->user_id,
                'name' => trim(implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name]))) ?: $user->email,
                'email' => $user->email,
                'roles' => $user->roles->map(fn ($role): array => [
                    'code' => $role->role_code,
                    'name' => $role->role_name,
                ])->values()->all(),
            ])->values()->all();
        }

        $response = response()->json([
            'data' => $data,
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);

        // Add ETag and private Cache-Control for aggregate lookups
        $etag = md5((string) $response->getContent());
        $response->setEtag($etag);
        $response->header('Cache-Control', 'private, max-age=30, must-revalidate');

        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=30, must-revalidate',
            ]);
        }

        return $response;
    }
}
