<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Product extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'category_id', 'sku', 'name', 'description', 'sat_product_key', 'sat_unit_key',
        'cost', 'price', 'tax_rate', 'min_stock', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'price' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductStock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    public function stockIn(?Warehouse $warehouse): int
    {
        if (! $warehouse) {
            return $this->stock;
        }

        return (int) ($this->relationLoaded('stocks')
            ? $this->stocks->firstWhere('warehouse_id', $warehouse->id)?->stock
            : $this->stocks()->where('warehouse_id', $warehouse->id)->value('stock'));
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @param Builder<Product> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @param Builder<Product> $query */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock', '<=', 'min_stock');
    }

    /** @param Builder<Product> $query */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn ($q) => $q->where(fn ($q) => $q
            ->where('name', 'like', "%{$term}%")
            ->orWhere('sku', 'like', "%{$term}%")));
    }

    public function isLowStock(): bool
    {
        return $this->stock <= $this->min_stock;
    }

    public function priceWithTax(): float
    {
        return round((float) $this->price * (1 + (float) $this->tax_rate), 2);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['sku', 'name', 'category_id', 'price', 'tax_rate', 'min_stock', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('productos');
    }
}
