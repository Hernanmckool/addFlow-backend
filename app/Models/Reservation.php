<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    use BelongsToTenant, HasUuids;

    public const TYPE_RESERVED = 'reserved';
    public const TYPE_OCCUPIED = 'occupied';
    public const TYPE_MAINTENANCE = 'maintenance';
    public const TYPE_BLOCKED = 'blocked';

    public const TYPES = [
        self::TYPE_RESERVED,
        self::TYPE_OCCUPIED,
        self::TYPE_MAINTENANCE,
        self::TYPE_BLOCKED,
    ];

    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'asset_id',
        'client_id',
        'type',
        'status',
        'starts_at',
        'ends_at',
        'total_amount',
        'currency',
        'reference_type',
        'reference_id',
        'notes',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'total_amount' => 'decimal:2',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Scope: reservations that overlap with a given date range.
     * Overlap logic: existing.starts_at <= query.end AND existing.ends_at >= query.start
     */
    public function scopeOverlapping(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->where('starts_at', '<=', $endDate)
                     ->where('ends_at', '>=', $startDate);
    }

    /**
     * Scope: reservations for a specific asset.
     */
    public function scopeForAsset(Builder $query, string $assetId): Builder
    {
        return $query->where('asset_id', $assetId);
    }
}
