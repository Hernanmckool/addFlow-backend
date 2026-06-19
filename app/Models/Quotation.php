<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CONVERTED = 'converted';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_ACCEPTED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CONVERTED,
    ];

    public const VALID_TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_SENT, self::STATUS_REJECTED],
        self::STATUS_SENT => [self::STATUS_ACCEPTED, self::STATUS_REJECTED, self::STATUS_EXPIRED],
        self::STATUS_ACCEPTED => [self::STATUS_CONVERTED, self::STATUS_REJECTED],
        self::STATUS_REJECTED => [],
        self::STATUS_EXPIRED => [],
        self::STATUS_CONVERTED => [],
    ];

    protected $fillable = [
        'tenant_id',
        'client_id',
        'created_by',
        'number',
        'status',
        'valid_until',
        'subtotal',
        'discount_percent',
        'discount_amount',
        'total',
        'currency',
        'notes',
    ];

    protected $casts = [
        'valid_until' => 'date',
        'subtotal' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function canTransitionTo(string $newStatus): bool
    {
        $allowed = self::VALID_TRANSITIONS[$this->status] ?? [];
        return in_array($newStatus, $allowed);
    }

    /**
     * Generate next quotation number for the tenant.
     */
    public static function generateNumber(): string
    {
        $year = now()->format('Y');
        $lastNumber = static::where('number', 'like', "COT-{$year}-%")
            ->orderByRaw("CAST(SUBSTRING(number FROM 'COT-\\d{4}-(\\d+)') AS INTEGER) DESC")
            ->value('number');

        if ($lastNumber && preg_match('/COT-\d{4}-(\d+)/', $lastNumber, $matches)) {
            $next = (int) $matches[1] + 1;
        } else {
            $next = 1;
        }

        return sprintf("COT-%s-%04d", $year, $next);
    }

    /**
     * Recalculate totals from items.
     */
    public function recalculateTotals(): void
    {
        $subtotal = $this->items()->sum('line_total');
        $discountAmount = round($subtotal * ((float) $this->discount_percent / 100), 2);
        $total = $subtotal - $discountAmount;

        $this->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'total' => $total,
        ]);
    }
}
