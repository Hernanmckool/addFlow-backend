<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderAsset extends Model
{
    use HasUuids;

    protected $fillable = [
        'work_order_id',
        'campaign_asset_id',
        'notes',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function campaignAsset(): BelongsTo
    {
        return $this->belongsTo(CampaignAsset::class);
    }
}
