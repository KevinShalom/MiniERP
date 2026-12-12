<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStock extends Model
{
    protected $fillable = ['product_id', 'warehouse_id', 'min_stock', 'location'];

    protected function casts(): array
    {
        return ['stock' => 'integer', 'min_stock' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Mínimo efectivo: el del almacén o, si no tiene, el general del producto. */
    public function effectiveMin(): int
    {
        return $this->min_stock ?? $this->product->min_stock;
    }

    public function isLow(): bool
    {
        return $this->stock <= $this->effectiveMin();
    }

    /**
     * Existencias en o bajo su mínimo (del almacén o, si es nulo, del producto).
     *
     * @param  Builder<ProductStock>  $query
     */
    public function scopeLow(Builder $query): Builder
    {
        return $query->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->where('products.is_active', true)
            ->whereNull('products.deleted_at')
            ->whereRaw('product_stocks.stock <= COALESCE(product_stocks.min_stock, products.min_stock)')
            ->select('product_stocks.*');
    }
}
