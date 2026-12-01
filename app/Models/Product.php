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

class Product extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'provider_id',
        'category_id',
        'name',
        'slug',
        'sku',
        'internal_code',
        'description',
        'cost_price_bob',
        'suggested_price_bob',
        'min_price_bob',
        'max_price_bob',
        'weight_kg',
        'status',
        'is_cod_available',
        'images',
        'attributes',
    ];

    protected $casts = [
        'cost_price_bob' => 'decimal:2',
        'suggested_price_bob' => 'decimal:2',
        'min_price_bob' => 'decimal:2',
        'max_price_bob' => 'decimal:2',
        'weight_kg' => 'decimal:3',
        'is_cod_available' => 'boolean',
        'images' => 'array',
        'attributes' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->internal_code)) {
                $product->internal_code = static::generateNextInternalCode();
            }
        });
    }

    /**
     * Genera el siguiente Código Interno oficial de Bolidrop (ej. BLD-PRD-000001).
     */
    public static function generateNextInternalCode(): string
    {
        $count = static::withoutGlobalScopes()->count();
        $next = $count + 1;

        $highest = static::withoutGlobalScopes()
            ->where('internal_code', 'LIKE', 'BLD-PRD-%')
            ->orderByRaw('CAST(SUBSTRING(internal_code, 9) AS UNSIGNED) DESC')
            ->value('internal_code');

        if ($highest && preg_match('/BLD-PRD-(\d+)/', $highest, $matches)) {
            $next = max($next, ((int) $matches[1]) + 1);
        }

        do {
            $candidate = 'BLD-PRD-' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $exists = static::withoutGlobalScopes()->where('internal_code', $candidate)->exists();
            if ($exists) {
                $next++;
            }
        } while ($exists);

        return $candidate;
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function warehouseInventories(): HasMany
    {
        return $this->hasMany(WarehouseInventory::class);
    }

    /**
     * Relación N:M directa con Almacenes a través de warehouse_inventories.
     * Evita duplicar productos o imágenes al distribuir un mismo SKU en múltiples bodegas.
     */
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'warehouse_inventories')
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
     * Scope: productos asignados a un almacén específico (opcionalmente solo con stock > 0).
     */
    public function scopeInWarehouse(Builder $query, string $warehouseId, bool $onlyInStock = false): Builder
    {
        return $query->whereHas('warehouseInventories', function (Builder $q) use ($warehouseId, $onlyInStock) {
            $q->where('warehouse_id', $warehouseId)
              ->whereHas('warehouse', fn (Builder $wq) => $wq->where('is_active', true));
            if ($onlyInStock) {
                $q->where('stock_available', '>', 0);
            }
        });
    }

    /**
     * Scope: productos presentes en cualquier almacén activo de un departamento o ciudad.
     */
    public function scopeInDepartment(Builder $query, string $department, bool $onlyInStock = true): Builder
    {
        return $query->whereHas('warehouseInventories', function (Builder $q) use ($department, $onlyInStock) {
            if ($onlyInStock) {
                $q->where('stock_available', '>', 0);
            }
            $q->whereHas('warehouse', function (Builder $wq) use ($department) {
                $wq->where('is_active', true)
                   ->where(function (Builder $dq) use ($department) {
                       $dq->where('department', $department)
                          ->orWhere('city', 'like', "%{$department}%");
                   });
            });
        });
    }

    /**
     * Scope: productos visibles en el catálogo según el perfil del usuario.
     */
    public function scopeVisibleInCatalog(Builder $query, ?User $user = null): Builder
    {
        $query->where('status', 'published')->where('is_cod_available', true);

        // Admin y proveedores pueden auditar todos los publicados;
        // dropshippers/público solo ven productos con al menos un inventario visible o sin restricciones bloqueantes
        if ($user && ($user->isTenantAdmin() || $user->isSuperAdmin())) {
            return $query;
        }

        $visibilityColumn = ($user && $user->role === 'dropshipper') ? 'visible_sellers' : 'visible_public';

        return $query->where(function (Builder $q) use ($visibilityColumn) {
            $q->whereHas('warehouseInventories', function (Builder $iq) use ($visibilityColumn) {
                $iq->where($visibilityColumn, true)
                   ->whereHas('warehouse', fn (Builder $wq) => $wq->where('is_active', true));
            })->orDoesntHave('warehouseInventories');
        });
    }

    public function getTotalAvailableStockAttribute(): int
    {
        return (int) $this->warehouseInventories()->sum('stock_available');
    }
}

