<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, HasUuids;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'role',
        'phone',
        'document_id',
        'company_or_store_name',
        'city',
        'department',
        'is_active',
        'password',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isTenantAdmin(): bool
    {
        return $this->role === 'tenant_admin';
    }

    /**
     * Verifica si el usuario posee privilegios administrativos globales del tenant.
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['tenant_admin', 'admin', 'superadmin'], true);
    }

    public function isProvider(): bool
    {
        return $this->role === 'provider';
    }

    public function isDropshipper(): bool
    {
        return $this->role === 'dropshipper';
    }

    public function isCarrierAgent(): bool
    {
        return $this->role === 'carrier_agent';
    }

    public function isCarrier(): bool
    {
        return in_array($this->role, ['carrier', 'carrier_agent'], true);
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'dropshipper_id');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}

