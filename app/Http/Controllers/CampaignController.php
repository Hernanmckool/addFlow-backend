<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignAsset;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CampaignController extends Controller
{
    /**
     * List campaigns.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Campaign::with(['client', 'createdBy'])
            ->withCount('campaignAssets')
            ->orderBy('created_at', 'desc');

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate($request->input('per_page', 20)));
    }

    /**
     * Show a single campaign with assets.
     */
    public function show(Campaign $campaign): JsonResponse
    {
        $campaign->load(['client', 'createdBy', 'campaignAssets.asset', 'campaignAssets.reservation']);

        return response()->json($campaign);
    }

    /**
     * Create a campaign from confirmed reservations.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'client_id' => ['required', 'uuid', 'exists:clients,id'],
            'starts_at' => ['required', 'date', 'date_format:Y-m-d'],
            'ends_at' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reservation_ids' => ['required', 'array', 'min:1'],
            'reservation_ids.*' => ['required', 'uuid', 'exists:reservations,id'],
        ]);

        // Verify all reservations are confirmed and belong to the same client
        $reservations = Reservation::with('asset')
            ->whereIn('id', $validated['reservation_ids'])
            ->get();

        foreach ($reservations as $reservation) {
            if ($reservation->status !== Reservation::STATUS_CONFIRMED) {
                return response()->json([
                    'message' => 'Todas las reservas deben estar confirmadas.',
                    'errors' => ['reservation_ids' => ["La reserva para '{$reservation->asset->name}' no está confirmada."]],
                ], 422);
            }

            if ($reservation->client_id !== $validated['client_id']) {
                return response()->json([
                    'message' => 'Todas las reservas deben pertenecer al mismo cliente seleccionado.',
                    'errors' => ['reservation_ids' => ['Las reservas no coinciden con el cliente.']],
                ], 422);
            }
        }

        $campaign = DB::transaction(function () use ($validated, $request, $reservations) {
            $campaign = Campaign::create([
                'client_id' => $validated['client_id'],
                'created_by' => $request->user()->id,
                'name' => $validated['name'],
                'status' => Campaign::STATUS_PLANNING,
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($reservations as $reservation) {
                CampaignAsset::create([
                    'campaign_id' => $campaign->id,
                    'asset_id' => $reservation->asset_id,
                    'reservation_id' => $reservation->id,
                    'starts_at' => $reservation->starts_at->format('Y-m-d'),
                    'ends_at' => $reservation->ends_at->format('Y-m-d'),
                ]);
            }

            return $campaign;
        });

        $campaign->load(['client', 'createdBy', 'campaignAssets.asset']);

        return response()->json($campaign, 201);
    }

    /**
     * Transition campaign status.
     */
    public function transition(Request $request, Campaign $campaign): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', Campaign::STATUSES)],
        ]);

        $newStatus = $validated['status'];

        if (!$campaign->canTransitionTo($newStatus)) {
            return response()->json([
                'message' => "No se puede cambiar de '{$campaign->status}' a '{$newStatus}'.",
                'errors' => ['status' => ['Transición no válida.']],
            ], 422);
        }

        $campaign->update(['status' => $newStatus]);
        $campaign->load(['client', 'createdBy', 'campaignAssets.asset']);

        return response()->json($campaign);
    }
}
