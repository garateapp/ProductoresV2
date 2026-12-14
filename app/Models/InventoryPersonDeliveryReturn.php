<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryPersonDeliveryReturn extends Model
{
    use Auditable;

    protected $fillable = [
        'codigo',
        'movement_id',
        'created_by',
        'destination_location_id',
        'person_id',
        'person_name',
        'person_position',
        'person_area',
        'returned_at',
        'notes',
    ];

    protected $casts = [
        'returned_at' => 'datetime',
    ];

    public function movement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'movement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function destinationLocation(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'destination_location_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'person_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryPersonDeliveryReturnItem::class, 'person_delivery_return_id');
    }
}

