<?php

namespace App\Http\Controllers\Api\V1\Species;

use App\Http\Controllers\Controller;
use App\Http\Requests\Species\SpeciesWriteRequest;
use App\Http\Resources\SpeciesReferenceResource;
use App\Models\MangroveSpecies;
use App\Services\Species\SpeciesCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SpeciesReferenceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'status' => ['sometimes', 'in:active,archived,all'],
            'sort' => ['sometimes', 'in:asc,desc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $query = MangroveSpecies::query();
        $status = $filters['status'] ?? 'active';
        if ($status !== 'all') {
            $query->where('is_active', $status === 'active');
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $term = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $names) use ($term): void {
                $names->whereRaw("LOWER(scientific_name) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(common_name) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(local_name) LIKE ? ESCAPE '!'", [$term]);
            });
        }

        $direction = ($filters['sort'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $records = $query->orderByRaw('LOWER(scientific_name) '.$direction)
            ->orderBy('species_id')->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => SpeciesReferenceResource::collection($records->getCollection())->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'page' => $records->currentPage(),
                'per_page' => $records->perPage(),
                'total' => $records->total(),
                'last_page' => $records->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $species): JsonResponse
    {
        $record = MangroveSpecies::query()->with('growthModels')->findOrFail($species);

        return response()->json([
            'data' => (new SpeciesReferenceResource($record))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function store(SpeciesWriteRequest $request, SpeciesCatalog $catalog): JsonResponse
    {
        return $this->saved($request, $catalog->write(null, $request->validated(), $request), 201);
    }

    public function update(SpeciesWriteRequest $request, string $species, SpeciesCatalog $catalog): JsonResponse
    {
        return $this->saved($request, $catalog->write($species, $request->validated(), $request), 200);
    }

    public function destroy(Request $request, string $species, SpeciesCatalog $catalog): JsonResponse
    {
        $input = $request->validate(['confirm_name' => ['required', 'string', 'max:150']]);
        $catalog->delete($species, $input['confirm_name'], $request);

        return response()->json(['data' => ['species_id' => $species], 'meta' => ['request_id' => $request->attributes->get('request_id')]]);
    }

    private function saved(Request $request, MangroveSpecies $species, int $status): JsonResponse
    {
        return response()->json([
            'data' => (new SpeciesReferenceResource($species))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ], $status);
    }
}
