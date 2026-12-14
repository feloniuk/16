<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminNote extends Model
{
    /** @use HasFactory<\Database\Factories\AdminNoteFactory> */
    use HasFactory;

    public const VISIBILITY_PERSONAL = 'personal';

    public const VISIBILITY_SHARED = 'shared';

    protected $fillable = [
        'user_id',
        'body',
        'visibility',
        'source',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePersonal(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_PERSONAL);
    }

    public function scopeShared(Builder $query): Builder
    {
        return $query->where('visibility', self::VISIBILITY_SHARED);
    }

    /**
     * Admins see their own personal notes plus every shared note, directors see shared notes only, everyone else sees nothing.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->role === 'admin') {
            return $query->where(function (Builder $inner) use ($user) {
                $inner->where('visibility', self::VISIBILITY_SHARED)
                    ->orWhere(function (Builder $own) use ($user) {
                        $own->where('visibility', self::VISIBILITY_PERSONAL)
                            ->where('user_id', $user->id);
                    });
            });
        }

        if ($user->role === 'director') {
            return $query->where('visibility', self::VISIBILITY_SHARED);
        }

        return $query->whereRaw('1 = 0');
    }

    public function isShared(): bool
    {
        return $this->visibility === self::VISIBILITY_SHARED;
    }
}
