<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_OCCUPIED = 'occupied';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_OUT_OF_SERVICE = 'out_of_service';
    public const STATUS_DECOMMISSIONED = 'decommissioned';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ACTIVE,
        self::STATUS_OCCUPIED,
        self::STATUS_MAINTENANCE,
        self::STATUS_OUT_OF_SERVICE,
        self::STATUS_DECOMMISSIONED,
    ];

    public const VALID_TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_ACTIVE, self::STATUS_DECOMMISSIONED],
        self::STATUS_ACTIVE => [self::STATUS_OCCUPIED, self::STATUS_MAINTENANCE, self::STATUS_OUT_OF_SERVICE, self::STATUS_DECOMMISSIONED],
        self::STATUS_OCCUPIED => [self::STATUS_ACTIVE],
        self::STATUS_MAINTENANCE => [self::STATUS_ACTIVE, self::STATUS_OUT_OF_SERVICE],
        self::STATUS_OUT_OF_SERVICE => [self::STATUS_ACTIVE, self::STATUS_DECOMMISSIONED],
        self::STATUS_DECOMMISSIONED => [],
    ];

    protected $fillable = [
        'tenant_id',
        'asset_type_id',
        'zone_id',
        'name',
        'code',
        'address',
        'latitude',
        'longitude',
        'width',
        'height',
        'has_illumination',
        'orientation',
        'monthly_rate_amount',
        'monthly_rate_currency',
        'status',
        'photos',
        'notes',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'has_illumination' => 'boolean',
        'monthly_rate_amount' => 'decimal:2',
        'photos' => 'array',
    ];

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function canTransitionTo(string $newStatus): bool
    {
        $allowed = self::VALID_TRANSITIONS[$this->status] ?? [];

        return in_array($newStatus, $allowed);
    }
}
