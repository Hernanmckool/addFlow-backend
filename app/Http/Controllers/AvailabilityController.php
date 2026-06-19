<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availabilityService
    ) {}

    /**
     * Check availability of an asset for a date range.
     *
     * GET /api/assets/{asset}/availability?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD
     */
    public function check(Request $request, Asset $asset): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $result = $this->availabilityService->check(
            $asset,
            $validated['start_date'],
            $validated['end_date']
        );

        return response()->json($result);
    }
}
