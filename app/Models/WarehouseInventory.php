<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseInventory extends Model
{
    use HasFactory;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    private const NUMBER_PREFIX = 'INV-';

    private const NUMBER_PAD_LENGTH = 6;

    protected $fillable = [
        'inventory_number', 'user_id', 'inventory_date', 'status', 'notes',
    ];

    protected $casts = [
        'inventory_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model): void {
            if (empty($model->inventory_number)) {
                $model->inventory_number = static::nextInventoryNumber();
            }

            if (empty($model->inventory_date)) {
                $model->inventory_date = now()->toDateString();
            }
        });
    }

    /**
     * Next free number of the current year in the visible format INV-YYYY-000001.
     *
     * Built from the highest sequence already used this year (never from the row count, which
     * repeats a number after a deletion). The read is a locking one, so inside a transaction
     * it sees numbers committed by concurrent requests; a remaining collision surfaces as a
     * unique violation that the caller retries.
     */
    public static function nextInventoryNumber(): string
    {
        $prefix = self::NUMBER_PREFIX.now()->format('Y').'-';

        $lastSequence = static::query()
            ->where('inventory_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('inventory_number')
            ->map(fn (string $number): int => (int) substr($number, strlen($prefix)))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($lastSequence + 1), self::NUMBER_PAD_LENGTH, '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WarehouseInventoryItem::class, 'warehouse_inventory_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_IN_PROGRESS => '<span class="badge bg-warning">В процесі</span>',
            self::STATUS_COMPLETED => '<span class="badge bg-success">Завершена</span>',
            default => '<span class="badge bg-secondary">'.e(ucfirst((string) $this->status)).'</span>'
        };
    }

    public function getTotalDiscrepanciesAttribute(): int
    {
        return $this->items()->where('difference', '!=', 0)->count();
    }
}
