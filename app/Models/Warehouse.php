<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;
    protected $fillable = [
        'tenant_id',
        'provider_id',
        'name',
        'code',
        'department',
        'city',
        'address',
        'latitude',
        'longitude',
        'contact_phone',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    public function inventories(): HasMany
    {
        return $this->hasMany(WarehouseInventory::class);
    }

    /**
     * Relación N:M directa con Productos a través de warehouse_inventories.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'warehouse_inventories')
            ->withPivot([
                'id',
                'stock_physical',
                'stock_reserved',
                'stock_available',
                'visible_public',
                'visible_sellers',
            ])
            ->withTimestamps();
    }

    /**
     * Indica si es una megabodega central creada por el Administrador (provider_id = null).
     */
    public function isCentral(): bool
    {
        return empty($this->provider_id);
    }

    /**
     * Scope: Almacenes elegibles para asignación de productos según el perfil del usuario.
     * - Admin: todos los almacenes del tenant.
     * - Proveedor: sus propios almacenes + almacenes centrales del Admin (provider_id IS NULL).
     */
    public function scopeAssignableBy(Builder $query, User $user): Builder
    {
        if ($user->isTenantAdmin() || $user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isProvider()) {
            return $query->where(function (Builder $q) use ($user) {
                $q->where('provider_id', $user->id)
                  ->orWhereNull('provider_id');
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public function sellerReserves(): HasMany
    {
        return $this->hasMany(WarehouseSellerReserve::class);
    }

    public function stockTransfersOut(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'from_warehouse_id');
    }

    public function stockTransfersIn(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'to_warehouse_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    /** Stock total disponible del almacén */
    public function getTotalStockAttribute(): int
    {
        return (int) $this->inventories()->sum('stock_available');
    }

    /** Número de productos únicos con stock > 0 en este almacén */
    public function getActiveProductsCountAttribute(): int
    {
        return $this->inventories()->where('stock_available', '>', 0)->count();
    }
}

