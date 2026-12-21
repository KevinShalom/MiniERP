<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Precio especial de un producto en una lista, a partir de cierta cantidad. */
class PriceListItem extends Model
{
    protected $fillable = ['product_id', 'min_quantity', 'price'];

    protected function casts(): array
    {
        return ['min_quantity' => 'integer', 'price' => 'decimal:2'];
    }

    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
