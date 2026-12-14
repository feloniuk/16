<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One counted row of a stock-take: warehouse_inventory_id -> warehouse_inventories,
 * inventory_id -> room_inventory. The stock row may be gone by the time the stock-take
 * is opened again, so every reader must treat inventoryItem as nullable.
 */
class WarehouseInventoryItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'warehouse_inventory_id',
        'inventory_id',
        'system_quantity',
        'actual_quantity',
        'difference',
        'note',
    ];

    protected $casts = [
        'system_quantity' => 'integer',
        'actual_quantity' => 'integer',
        'difference' => 'integer',
    ];

    public function warehouseInventory(): BelongsTo
    {
        return $this->belongsTo(WarehouseInventory::class, 'warehouse_inventory_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(RoomInventory::class, 'inventory_id');
    }

    /**
     * Alias of inventoryItem kept for older callers.
     */
    public function warehouseItem(): BelongsTo
    {
        return $this->inventoryItem();
    }

    public function getDifferenceStatusAttribute(): string
    {
        if ($this->difference > 0) {
            return '<span class="badge bg-success">+'.$this->difference.'</span>';
        }

        if ($this->difference < 0) {
            return '<span class="badge bg-danger">'.$this->difference.'</span>';
        }

        return '<span class="badge bg-light text-dark">0</span>';
    }
}
