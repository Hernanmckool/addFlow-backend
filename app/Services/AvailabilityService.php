<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Reservation;

class AvailabilityService
{
    /**
     * Check availability of an asset for a given date range.
     *
     * @return array{available: bool, asset_status: string, conflicts: array, checked_range: array}
     */
    public function check(Asset $asset, string $startDate, string $endDate): array
    {
        $checkedRange = [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];

        // Only active assets can be reserved
        if ($asset->status !== Asset::STATUS_ACTIVE) {
            return [
                'available' => false,
                'asset_status' => $asset->status,
                'reason' => 'Asset is not in active status.',
                'conflicts' => [],
                'checked_range' => $checkedRange,
            ];
        }

        // Find overlapping reservations for this asset within the same tenant
        $conflicts = Reservation::forAsset($asset->id)
            ->overlapping($startDate, $endDate)
            ->get(['id', 'type', 'starts_at', 'ends_at', 'notes']);

        $available = $conflicts->isEmpty();

        return [
            'available' => $available,
            'asset_status' => $asset->status,
            'conflicts' => $conflicts->map(fn ($r) => [
                'id' => $r->id,
                'type' => $r->type,
                'starts_at' => $r->starts_at->toDateString(),
                'ends_at' => $r->ends_at->toDateString(),
                'notes' => $r->notes,
            ])->values()->toArray(),
            'checked_range' => $checkedRange,
        ];
    }
}
