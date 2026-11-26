<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\OrganizationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationRequestIndexController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = OrganizationRequest::query()
            ->where('is_deleted', false)
            ->where(function ($q): void {
                $q->whereNull('created_organization_id')
                    ->orWhereHas('createdOrganization');
            });

        if ($request->has('status') && is_string($request->input('status'))) {
            $query->where('status', $request->input('status'));
        }

        $requests = $query->orderByDesc('created_at')->get();

        return response()->json([
            'data' => OrganizationRequestResource::collection($requests)->resolve($request),
            'meta' => [
                'total' => $requests->count(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
