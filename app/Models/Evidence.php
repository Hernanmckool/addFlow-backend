<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Evidence extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'evidences';

    public const TYPE_BEFORE = 'before';
    public const TYPE_AFTER = 'after';
    public const TYPE_PROOF = 'proof';

    public const TYPES = [
        self::TYPE_BEFORE,
        self::TYPE_AFTER,
        self::TYPE_PROOF,
    ];

    protected $fillable = [
        'tenant_id',
        'work_order_id',
        'campaign_asset_id',
        'uploaded_by',
        'type',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'notes',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    protected $appends = ['url'];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function campaignAsset(): BelongsTo
    {
        return $this->belongsTo(CampaignAsset::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getUrlAttribute(): ?string
    {
        if (!$this->file_path) {
            return null;
        }

        // Use the public MinIO URL (accessible from browser)
        $publicEndpoint = env('AWS_PUBLIC_URL', 'http://localhost:9000');
        $bucket = env('AWS_BUCKET', 'adflow-evidences');

        return "{$publicEndpoint}/{$bucket}/{$this->file_path}";
    }
}
