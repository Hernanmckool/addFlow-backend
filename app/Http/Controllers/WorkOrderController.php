<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\WorkOrder;
use App\Models\WorkOrderAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkOrderController extends Controller
{
    /**
     * List work orders.
     */
    public function index(Request $request): JsonResponse
    {
        $query = WorkOrder::with(['campaign', 'assignedTo', 'createdBy'])
            ->withCount('workOrderAssets')
            ->orderBy('scheduled_date', 'asc');

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->has('campaign_id')) {
            $query->where('campaign_id', $request->input('campaign_id'));
        }

        return response()->json($query->paginate($request->input('per_page', 20)));
    }

    /**
     * Show a single work order with assets.
     */
    public function show(WorkOrder $workOrder): JsonResponse
    {
        $workOrder->load([
            'campaign.client',
            'assignedTo',
            'createdBy',
            'workOrderAssets.campaignAsset.asset',
        ]);

        return response()->json($workOrder);
    }

    /**
     * Create a work order from a campaign.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['required', 'uuid', 'exists:campaigns,id'],
            'type' => ['required', 'string', 'in:' . implode(',', WorkOrder::TYPES)],
            'scheduled_date' => ['required', 'date', 'date_format:Y-m-d'],
            'assigned_to' => ['nullable', 'uuid', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'campaign_asset_ids' => ['required', 'array', 'min:1'],
            'campaign_asset_ids.*' => ['required', 'uuid', 'exists:campaign_assets,id'],
        ]);

        // Verify campaign is in planning or active
        $campaign = Campaign::findOrFail($validated['campaign_id']);
        if (!in_array($campaign->status, [Campaign::STATUS_PLANNING, Campaign::STATUS_ACTIVE])) {
            return response()->json([
                'message' => 'Solo se pueden crear OTs para campañas en planificación o activas.',
                'errors' => ['campaign_id' => ['La campaña debe estar en estado planning o active.']],
            ], 422);
        }

        // Determine initial status
        $initialStatus = ($validated['assigned_to'] ?? null)
            ? WorkOrder::STATUS_ASSIGNED
            : WorkOrder::STATUS_PENDING;

        $workOrder = DB::transaction(function () use ($validated, $request, $initialStatus) {
            $workOrder = WorkOrder::create([
                'campaign_id' => $validated['campaign_id'],
                'assigned_to' => $validated['assigned_to'] ?? null,
                'created_by' => $request->user()->id,
                'type' => $validated['type'],
                'status' => $initialStatus,
                'scheduled_date' => $validated['scheduled_date'],
                'description' => $validated['description'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['campaign_asset_ids'] as $campaignAssetId) {
                WorkOrderAsset::create([
                    'work_order_id' => $workOrder->id,
                    'campaign_asset_id' => $campaignAssetId,
                ]);
            }

            return $workOrder;
        });

        $workOrder->load([
            'campaign.client',
            'assignedTo',
            'createdBy',
            'workOrderAssets.campaignAsset.asset',
        ]);

        return response()->json($workOrder, 201);
    }

    /**
     * Transition work order status.
     */
    public function transition(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', WorkOrder::STATUSES)],
        ]);

        $newStatus = $validated['status'];

        if (!$workOrder->canTransitionTo($newStatus)) {
            return response()->json([
                'message' => "No se puede cambiar de '{$workOrder->status}' a '{$newStatus}'.",
                'errors' => ['status' => ['Transición no válida.']],
            ], 422);
        }

        $updateData = ['status' => $newStatus];

        if ($newStatus === WorkOrder::STATUS_COMPLETED) {
            $updateData['completed_date'] = now()->format('Y-m-d');
        }

        $workOrder->update($updateData);
        $workOrder->load([
            'campaign.client',
            'assignedTo',
            'createdBy',
            'workOrderAssets.campaignAsset.asset',
        ]);

        return response()->json($workOrder);
    }
}
