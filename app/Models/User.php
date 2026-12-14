<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Roles accepted by the users.role column.
     *
     * @var list<string>
     */
    public const ROLES = ['admin', 'director', 'warehouse_keeper', 'warehouse_manager'];

    protected $fillable = [
        'name',
        'email',
        'password',
        'telegram_id',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function workLogs(): HasMany
    {
        return $this->hasMany(WorkLog::class);
    }

    public function adminNotes(): HasMany
    {
        return $this->hasMany(AdminNote::class);
    }

    public function telegramProfile(): HasOne
    {
        return $this->hasOne(TelegramProfile::class, 'telegram_user_id', 'telegram_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function getRoleLabel(): string
    {
        return match ($this->role) {
            'admin' => 'Адміністратор',
            'director' => 'Директор',
            'warehouse_keeper' => 'Комірник',
            'warehouse_manager' => 'Завідувач складу',
            default => (string) $this->role,
        };
    }
}
