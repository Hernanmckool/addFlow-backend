<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Reservation;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService
    ) {}

    /**
     * List all reservations for the current tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Reservation::with(['asset', 'client'])
            ->orderBy('starts_at', 'desc');

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        $reservations = $query->paginate($request->input('per_page', 20));

        return response()->json($reservations);
    }

    /**
     * Show a single reservation.
     */
    public function show(Reservation $reservation): JsonResponse
    {
        $reservation->load(['asset', 'client']);

        return response()->json($reservation);
    }

    /**
     * Create a new reservation (directly confirmed for MVP).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'client_id' => ['required', 'uuid', 'exists:clients,id'],
            'starts_at' => ['required', 'date', 'date_format:Y-m-d'],
            'ends_at' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        // Verify asset is active
        $asset = Asset::findOrFail($validated['asset_id']);

        if ($asset->status !== Asset::STATUS_ACTIVE) {
            return response()->json([
                'message' => 'El activo no está disponible para reservas.',
                'errors' => ['asset_id' => ['El activo debe estar en estado activo para ser reservado.']],
            ], 422);
        }

        // Check availability
        $availability = $this->availabilityService->check(
            $asset,
            $validated['starts_at'],
            $validated['ends_at']
        );

        if (!$availability['available']) {
            return response()->json([
                'message' => 'El activo no está disponible para el rango seleccionado.',
                'errors' => ['starts_at' => ['Existe un conflicto de fechas con una reserva existente.']],
                'conflicts' => $availability['conflicts'],
            ], 422);
        }

        // Calculate total amount based on monthly rate
        $totalAmount = null;
        $currency = null;
        if ($asset->monthly_rate_amount) {
            $startDate = new \DateTime($validated['starts_at']);
            $endDate = new \DateTime($validated['ends_at']);
            $days = (int) $startDate->diff($endDate)->days + 1;
            $months = $days / 30;
            $totalAmount = round((float) $asset->monthly_rate_amount * $months, 2);
            $currency = $asset->monthly_rate_currency;
        }

        $reservation = Reservation::create([
            'asset_id' => $validated['asset_id'],
            'client_id' => $validated['client_id'],
            'type' => Reservation::TYPE_RESERVED,
            'status' => Reservation::STATUS_CONFIRMED,
            'starts_at' => $validated['starts_at'],
            'ends_at' => $validated['ends_at'],
            'total_amount' => $totalAmount,
            'currency' => $currency,
            'notes' => $validated['notes'] ?? null,
        ]);

        $reservation->load(['asset', 'client']);

        return response()->json($reservation, 201);
    }
}
