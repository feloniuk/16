<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PurchaseRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'request_number', 'user_id', 'status', 'description',
        'total_amount', 'requested_date', 'print_month', 'print_year', 'notes', 'archived_at',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'requested_date' => 'date',
        'print_year' => 'integer',
        'archived_at' => 'datetime',
    ];

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->request_number)) {
                $model->request_number = 'ZAY-'.date('Y').'-'.str_pad(static::count() + 1, 6, '0', STR_PAD_LEFT);
            }

            if (empty($model->print_year)) {
                $model->print_year = $model->requested_date ? date('Y', strtotime($model->requested_date)) : date('Y');
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function getStatusBadgeAttribute()
    {
        return match ($this->status) {
            'draft' => '<span class="badge bg-secondary">Чернетка</span>',
            'submitted' => '<span class="badge bg-warning">Подана</span>',
            'approved' => '<span class="badge bg-success">Затверджена</span>',
            'rejected' => '<span class="badge bg-danger">Відхилена</span>',
            'completed' => '<span class="badge bg-primary">Виконана</span>',
            default => '<span class="badge bg-light text-dark">'.ucfirst($this->status).'</span>'
        };
    }

    /**
     * Only a draft can be submitted for review.
     */
    public function canBeSubmitted(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * The author, an admin or a warehouse keeper may submit a request for review.
     */
    public function canBeSubmittedBy(User $user): bool
    {
        return $this->user_id === $user->id || in_array($user->role, ['admin', 'warehouse_keeper'], true);
    }

    /**
     * Moves the request from draft to review ("Подана").
     */
    public function markAsSubmitted(): void
    {
        $this->update(['status' => 'submitted']);
    }

    public function recalculateTotal()
    {
        $total = $this->items()->sum(DB::raw('quantity * COALESCE(estimated_price, 0)'));
        $this->update(['total_amount' => $total]);

        return $total;
    }
}
