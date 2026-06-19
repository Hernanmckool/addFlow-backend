<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $totalAssets = Asset::count();
        $activeAssets = Asset::where('status', Asset::STATUS_ACTIVE)->count();
        $occupiedAssets = Asset::where('status', Asset::STATUS_OCCUPIED)->count();
        $draftAssets = Asset::where('status', Asset::STATUS_DRAFT)->count();
        $maintenanceAssets = Asset::where('status', Asset::STATUS_MAINTENANCE)->count();

        $commercializable = $activeAssets + $occupiedAssets;
        $occupancyRate = $commercializable > 0
            ? round(($occupiedAssets / $commercializable) * 100, 1)
            : 0;

        return response()->json([
            'total_assets' => $totalAssets,
            'active_assets' => $activeAssets,
            'occupied_assets' => $occupiedAssets,
            'draft_assets' => $draftAssets,
            'maintenance_assets' => $maintenanceAssets,
            'occupancy_rate' => $occupancyRate,
        ]);
    }
}
