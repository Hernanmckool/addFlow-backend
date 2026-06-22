<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Campaign;
use App\Models\Evidence;
use App\Models\Reservation;
use App\Models\WorkOrder;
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

        // Reservation KPIs
        $totalReservations = Reservation::where('status', Reservation::STATUS_CONFIRMED)->count();
        $activeReservations = Reservation::where('status', Reservation::STATUS_CONFIRMED)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->count();
        $upcomingReservations = Reservation::where('status', Reservation::STATUS_CONFIRMED)
            ->where('starts_at', '>', now())
            ->count();
        $reservedRevenue = Reservation::where('status', Reservation::STATUS_CONFIRMED)
            ->sum('total_amount');

        // Campaign KPIs
        $totalCampaigns = Campaign::count();
        $activeCampaigns = Campaign::where('status', Campaign::STATUS_ACTIVE)->count();
        $planningCampaigns = Campaign::where('status', Campaign::STATUS_PLANNING)->count();

        // Work Order KPIs
        $pendingWorkOrders = WorkOrder::whereIn('status', [
            WorkOrder::STATUS_PENDING,
            WorkOrder::STATUS_ASSIGNED,
            WorkOrder::STATUS_IN_PROGRESS,
        ])->count();
        $completedWorkOrders = WorkOrder::where('status', WorkOrder::STATUS_COMPLETED)->count();

        // Evidence KPIs
        $totalEvidences = Evidence::count();
        $workOrdersWithEvidence = Evidence::distinct('work_order_id')->count('work_order_id');

        return response()->json([
            'total_assets' => $totalAssets,
            'active_assets' => $activeAssets,
            'occupied_assets' => $occupiedAssets,
            'draft_assets' => $draftAssets,
            'maintenance_assets' => $maintenanceAssets,
            'occupancy_rate' => $occupancyRate,
            'total_reservations' => $totalReservations,
            'active_reservations' => $activeReservations,
            'upcoming_reservations' => $upcomingReservations,
            'reserved_revenue' => (float) $reservedRevenue,
            'total_campaigns' => $totalCampaigns,
            'active_campaigns' => $activeCampaigns,
            'planning_campaigns' => $planningCampaigns,
            'pending_work_orders' => $pendingWorkOrders,
            'completed_work_orders' => $completedWorkOrders,
            'total_evidences' => $totalEvidences,
            'work_orders_with_evidence' => $workOrdersWithEvidence,
        ]);
    }
}
