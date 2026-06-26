<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Reservation;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuotationController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService
    ) {}

    /**
     * List quotations.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Quotation::with(['client', 'createdBy'])
            ->withCount('items')
            ->orderBy('created_at', 'desc');

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate($request->input('per_page', 20)));
    }

    /**
     * Show a single quotation with items.
     */
    public function show(Quotation $quotation): JsonResponse
    {
        $quotation->load(['client', 'createdBy', 'items.asset']);

        return response()->json($quotation);
    }

    /**
     * Create a new quotation with items.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => ['required', 'uuid', 'exists:clients,id'],
            'valid_until' => ['nullable', 'date', 'date_format:Y-m-d', 'after:today'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'items.*.starts_at' => ['required', 'date', 'date_format:Y-m-d'],
            'items.*.ends_at' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:items.*.starts_at'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $quotation = DB::transaction(function () use ($validated, $request) {
            $quotation = Quotation::create([
                'client_id' => $validated['client_id'],
                'created_by' => $request->user()->id,
                'number' => Quotation::generateNumber(),
                'status' => Quotation::STATUS_DRAFT,
                'valid_until' => $validated['valid_until'] ?? null,
                'discount_percent' => $validated['discount_percent'] ?? 0,
                'currency' => $validated['currency'] ?? 'USD',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $itemData) {
                $this->buildItem($quotation, $itemData);
            }

            $quotation->recalculateTotals();
            $quotation->refresh();

            return $quotation;
        });

        $quotation->load(['client', 'createdBy', 'items.asset']);

        return response()->json($quotation, 201);
    }

    /**
     * Update a draft quotation. Only quotations in 'draft' status can be edited.
     */
    public function update(Request $request, Quotation $quotation): JsonResponse
    {
        if ($quotation->status !== Quotation::STATUS_DRAFT) {
            return response()->json([
                'message' => 'Solo se pueden editar cotizaciones en estado borrador.',
                'errors' => ['status' => ['La cotización debe estar en estado "draft".']],
            ], 422);
        }

        $validated = $request->validate([
            'client_id' => ['required', 'uuid', 'exists:clients,id'],
            'valid_until' => ['nullable', 'date', 'date_format:Y-m-d', 'after:today'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'items.*.starts_at' => ['required', 'date', 'date_format:Y-m-d'],
            'items.*.ends_at' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:items.*.starts_at'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $quotation = DB::transaction(function () use ($validated, $quotation) {
            $quotation->update([
                'client_id' => $validated['client_id'],
                'valid_until' => $validated['valid_until'] ?? null,
                'discount_percent' => $validated['discount_percent'] ?? 0,
                'currency' => $validated['currency'] ?? $quotation->currency,
                'notes' => $validated['notes'] ?? null,
            ]);

            // Replace items, then recalculate using the same logic as creation.
            $quotation->items()->delete();

            foreach ($validated['items'] as $itemData) {
                $this->buildItem($quotation, $itemData);
            }

            $quotation->recalculateTotals();
            $quotation->refresh();

            return $quotation;
        });

        $quotation->load(['client', 'createdBy', 'items.asset']);

        return response()->json($quotation);
    }

    /**
     * Build a single quotation item, deriving price/months from the asset and range.
     * Shared between store() and update() so totals are computed consistently.
     */
    private function buildItem(Quotation $quotation, array $itemData): void
    {
        $asset = Asset::findOrFail($itemData['asset_id']);
        $startDate = new \DateTime($itemData['starts_at']);
        $endDate = new \DateTime($itemData['ends_at']);
        $days = (int) $startDate->diff($endDate)->days + 1;
        $quantityMonths = round($days / 30, 2);
        $unitPrice = (float) ($asset->monthly_rate_amount ?? 0);
        $lineTotal = round($unitPrice * $quantityMonths, 2);

        QuotationItem::create([
            'quotation_id' => $quotation->id,
            'asset_id' => $itemData['asset_id'],
            'starts_at' => $itemData['starts_at'],
            'ends_at' => $itemData['ends_at'],
            'unit_price' => $unitPrice,
            'quantity_months' => $quantityMonths,
            'line_total' => $lineTotal,
            'notes' => $itemData['notes'] ?? null,
        ]);
    }

    /**
     * Transition quotation status.
     */
    public function transition(Request $request, Quotation $quotation): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', Quotation::STATUSES)],
        ]);

        $newStatus = $validated['status'];

        if (!$quotation->canTransitionTo($newStatus)) {
            return response()->json([
                'message' => "No se puede cambiar de '{$quotation->status}' a '{$newStatus}'.",
                'errors' => ['status' => ["Transición no válida."]],
            ], 422);
        }

        $quotation->update(['status' => $newStatus]);
        $quotation->load(['client', 'createdBy', 'items.asset']);

        return response()->json($quotation);
    }

    /**
     * Convert an accepted quotation into confirmed reservations.
     */
    public function convert(Quotation $quotation): JsonResponse
    {
        if ($quotation->status !== Quotation::STATUS_ACCEPTED) {
            return response()->json([
                'message' => 'Solo se pueden convertir cotizaciones aceptadas.',
                'errors' => ['status' => ['La cotización debe estar en estado "accepted".']],
            ], 422);
        }

        $quotation->load('items.asset');

        // Check availability for all items
        $conflicts = [];
        foreach ($quotation->items as $item) {
            $result = $this->availabilityService->check(
                $item->asset,
                $item->starts_at->format('Y-m-d'),
                $item->ends_at->format('Y-m-d')
            );

            if (!$result['available']) {
                $conflicts[] = [
                    'asset_id' => $item->asset_id,
                    'asset_name' => $item->asset->name,
                    'starts_at' => $item->starts_at->format('Y-m-d'),
                    'ends_at' => $item->ends_at->format('Y-m-d'),
                    'reason' => $result['reason'] ?? 'Conflicto de fechas',
                ];
            }
        }

        if (!empty($conflicts)) {
            return response()->json([
                'message' => 'No se puede convertir: algunos activos no están disponibles.',
                'conflicts' => $conflicts,
            ], 422);
        }

        // Create reservations
        $reservations = DB::transaction(function () use ($quotation) {
            $created = [];

            foreach ($quotation->items as $item) {
                $created[] = Reservation::create([
                    'asset_id' => $item->asset_id,
                    'client_id' => $quotation->client_id,
                    'type' => Reservation::TYPE_RESERVED,
                    'status' => Reservation::STATUS_CONFIRMED,
                    'starts_at' => $item->starts_at->format('Y-m-d'),
                    'ends_at' => $item->ends_at->format('Y-m-d'),
                    'total_amount' => $item->line_total,
                    'currency' => $quotation->currency,
                    'reference_type' => 'quotation',
                    'reference_id' => $quotation->id,
                    'notes' => "Convertida desde cotización {$quotation->number}",
                ]);
            }

            $quotation->update(['status' => Quotation::STATUS_CONVERTED]);

            return $created;
        });

        return response()->json([
            'message' => 'Cotización convertida exitosamente.',
            'quotation_status' => 'converted',
            'reservations_created' => count($reservations),
        ]);
    }
}
