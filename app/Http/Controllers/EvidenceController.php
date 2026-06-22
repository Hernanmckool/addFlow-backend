<?php

namespace App\Http\Controllers;

use App\Models\Evidence;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EvidenceController extends Controller
{
    /**
     * List evidences for a work order.
     */
    public function index(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $evidences = Evidence::where('work_order_id', $workOrder->id)
            ->with(['uploadedBy', 'campaignAsset.asset'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => $evidences]);
    }

    /**
     * Upload one or more evidence photos for a work order.
     */
    public function store(Request $request, WorkOrder $workOrder): JsonResponse
    {
        // Only allow evidences for in_progress or completed work orders
        if (!in_array($workOrder->status, [WorkOrder::STATUS_IN_PROGRESS, WorkOrder::STATUS_COMPLETED])) {
            return response()->json([
                'message' => 'Solo se pueden cargar evidencias en OTs en progreso o completadas.',
                'errors' => ['work_order' => ['La OT debe estar en estado in_progress o completed.']],
            ], 422);
        }

        $validated = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'], // 10MB max
            'type' => ['required', 'string', 'in:' . implode(',', Evidence::TYPES)],
            'campaign_asset_id' => ['nullable', 'uuid', 'exists:campaign_assets,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $evidences = [];

        foreach ($request->file('photos') as $photo) {
            $tenantId = app('current_tenant_id');
            $path = "evidences/{$tenantId}/{$workOrder->id}";
            $storedPath = $photo->store($path, 's3');

            $evidences[] = Evidence::create([
                'work_order_id' => $workOrder->id,
                'campaign_asset_id' => $validated['campaign_asset_id'] ?? null,
                'uploaded_by' => $request->user()->id,
                'type' => $validated['type'],
                'file_path' => $storedPath,
                'file_name' => $photo->getClientOriginalName(),
                'mime_type' => $photo->getMimeType(),
                'file_size' => $photo->getSize(),
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        // Load relations for response
        $evidences = Evidence::whereIn('id', array_map(fn ($e) => $e->id, $evidences))
            ->with(['uploadedBy', 'campaignAsset.asset'])
            ->get();

        return response()->json(['data' => $evidences], 201);
    }

    /**
     * Delete an evidence.
     */
    public function destroy(WorkOrder $workOrder, Evidence $evidence): JsonResponse
    {
        if ($evidence->work_order_id !== $workOrder->id) {
            return response()->json(['message' => 'Evidencia no pertenece a esta OT.'], 404);
        }

        // Delete file from storage
        if ($evidence->file_path) {
            Storage::disk('s3')->delete($evidence->file_path);
        }

        $evidence->delete();

        return response()->json(['message' => 'Evidencia eliminada.']);
    }
}
