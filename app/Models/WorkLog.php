<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkLog extends Model
{
    /** @use HasFactory<\Database\Factories\WorkLogFactory> */
    use HasFactory;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DONE = 'done';

    protected $fillable = [
        'work_type',
        'description',
        'branch_id',
        'room_number',
        'performed_at',
        'user_id',
        'loggable_type',
        'loggable_id',
        'notes',
        'status',
        'completed_at',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'performed_at' => 'date',
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function loggable()
    {
        return $this->morphTo();
    }

    public function scopeByWorkType($query, $workType)
    {
        return $query->where('work_type', $workType);
    }

    public function scopeByBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('performed_at', [$startDate, $endDate]);
    }

    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('description', 'like', "%{$search}%")
                ->orWhere('room_number', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%");
        });
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_IN_PROGRESS);
    }

    public function scopeDone(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DONE);
    }

    public function isInProgress(): bool
    {
        return $this->status === self::STATUS_IN_PROGRESS;
    }

    public function markDone(): void
    {
        $this->status = self::STATUS_DONE;
        $this->completed_at = now();
        $this->save();
    }

    public function getStatusLabel(): string
    {
        return $this->isInProgress() ? 'В процесі' : 'Виконано';
    }

    public function getWorkTypeLabel(): string
    {
        return match ($this->work_type) {
            'inventory_transfer' => 'Переміщення інвентарю',
            'cartridge_replacement' => 'Заміна картриджа',
            'repair_sent' => 'Відправка на ремонт',
            'repair_returned' => 'Повернення з ремонту',
            'manual' => 'Інше',
            default => 'Невідомо',
        };
    }
}
