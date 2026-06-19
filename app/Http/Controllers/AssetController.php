<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Asset::with(['assetType', 'zone']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('asset_type_id')) {
            $query->where('asset_type_id', $request->input('asset_type_id'));
        }

        if ($request->filled('zone_id')) {
            $query->where('zone_id', $request->input('zone_id'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('code', 'ilike', "%{$search}%")
                    ->orWhere('address', 'ilike', "%{$search}%");
            });
        }

        $assets = $query->orderBy('created_at', 'desc')
            ->paginate($request->input('per_page', 15));

        return response()->json($assets);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'asset_type_id' => ['required', 'uuid', 'exists:asset_types,id'],
            'zone_id' => ['nullable', 'uuid', 'exists:zones,id'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'has_illumination' => ['boolean'],
            'orientation' => ['nullable', 'string', 'max:100'],
            'monthly_rate_amount' => ['nullable', 'numeric', 'min:0'],
            'monthly_rate_currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string'],
        ]);

        $validated['status'] = Asset::STATUS_DRAFT;

        $asset = Asset::create($validated);
        $asset->load(['assetType', 'zone']);

        return response()->json($asset, 201);
    }

    public function show(Asset $asset): JsonResponse
    {
        $asset->load(['assetType', 'zone']);

        return response()->json($asset);
    }

    public function update(Request $request, Asset $asset): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'asset_type_id' => ['sometimes', 'uuid', 'exists:asset_types,id'],
            'zone_id' => ['nullable', 'uuid', 'exists:zones,id'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'has_illumination' => ['boolean'],
            'orientation' => ['nullable', 'string', 'max:100'],
            'monthly_rate_amount' => ['nullable', 'numeric', 'min:0'],
            'monthly_rate_currency' => ['nullable', 'string', 'size:3'],
            'status' => ['sometimes', Rule::in(Asset::STATUSES)],
            'notes' => ['nullable', 'string'],
        ]);

        // Validate state transition if status is being changed
        if (isset($validated['status']) && $validated['status'] !== $asset->status) {
            if (! $asset->canTransitionTo($validated['status'])) {
                return response()->json([
                    'message' => "No es posible cambiar de '{$asset->status}' a '{$validated['status']}'.",
                ], 422);
            }
        }

        $asset->update($validated);
        $asset->load(['assetType', 'zone']);

        return response()->json($asset);
    }

    public function destroy(Asset $asset): JsonResponse
    {
        if ($asset->status !== Asset::STATUS_DRAFT) {
            return response()->json([
                'message' => 'Solo se pueden eliminar activos en estado borrador. Use la acción de dar de baja.',
            ], 422);
        }

        $asset->delete();

        return response()->json(null, 204);
    }
}
