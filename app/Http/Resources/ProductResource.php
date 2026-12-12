<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn () => $this->category?->name),
            'price' => (float) $this->price,
            'price_with_tax' => $this->priceWithTax(),
            'tax_rate' => (float) $this->tax_rate,
            'stock' => $this->stock,
            'stock_by_warehouse' => $this->whenLoaded('stocks', fn () => $this->stocks->map(fn ($s) => [
                'warehouse' => $s->warehouse?->code,
                'stock' => $s->stock,
                'location' => $s->location,
            ])->values()),
            'min_stock' => $this->min_stock,
            'low_stock' => $this->isLowStock(),
            'sat' => ['product_key' => $this->sat_product_key, 'unit_key' => $this->sat_unit_key],
            'is_active' => $this->is_active,
        ];
    }
}
