<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    public const TYPE_DIRECT = 'direct';
    public const TYPE_AGENCY = 'agency';
    public const TYPE_OTHER = 'other';

    public const STATUS_PROSPECT = 'prospect';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_DEACTIVATED = 'deactivated';

    protected $fillable = [
        'tenant_id',
        'name',
        'legal_name',
        'tax_id',
        'type',
        'status',
        'industry',
        'website',
        'payment_terms',
        'default_discount',
        'agency_commission',
        'notes',
        'assigned_seller_id',
    ];

    protected $casts = [
        'default_discount' => 'decimal:2',
        'agency_commission' => 'decimal:2',
    ];

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    public function primaryContact(): HasMany
    {
        return $this->hasMany(ClientContact::class)->where('is_primary', true);
    }

    public function assignedSeller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_seller_id');
    }
}
