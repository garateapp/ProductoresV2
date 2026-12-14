<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryPersonDeliveryReturnItem extends Model
{
    protected $fillable = [
        'person_delivery_return_id',
        'person_delivery_item_id',
        'material_id',
        'cantidad',
    ];

    protected $casts = [
        'cantidad' => 'decimal:4',
    ];

    public function personDeliveryReturn(): BelongsTo
    {
        return $this->belongsTo(InventoryPersonDeliveryReturn::class, 'person_delivery_return_id');
    }

    public function deliveryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryPersonDeliveryItem::class, 'person_delivery_item_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(InventoryMaterial::class, 'material_id');
    }
}
