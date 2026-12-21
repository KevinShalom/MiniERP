<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PriceListItem;
use App\Models\Product;

/**
 * Decide el precio unitario (sin IVA) de un producto para un cliente y una cantidad.
 *
 * Orden: precio especial de su lista para esa cantidad (el escalón más alto alcanzado),
 * si no, el % general de su lista sobre el precio base, y si no tiene lista, el precio base.
 */
class PriceResolver
{
    /** @return array{price: float, base: float, source: string} */
    public function resolve(Product $product, ?Customer $customer, int $quantity = 1): array
    {
        $base = round((float) $product->price, 2);
        $list = $customer?->priceList;

        if (! $list || ! $list->is_active) {
            return ['price' => $base, 'base' => $base, 'source' => 'Precio base'];
        }

        $special = PriceListItem::query()
            ->where('price_list_id', $list->id)
            ->where('product_id', $product->id)
            ->where('min_quantity', '<=', max(1, $quantity))
            ->orderByDesc('min_quantity')
            ->first();

        if ($special) {
            return [
                'price' => round((float) $special->price, 2),
                'base' => $base,
                'source' => $list->name.($special->min_quantity > 1 ? " · desde {$special->min_quantity} pzas" : ''),
            ];
        }

        if ((float) $list->discount_percent > 0) {
            return [
                'price' => round($base * (1 - (float) $list->discount_percent / 100), 2),
                'base' => $base,
                'source' => $list->name.' · −'.rtrim(rtrim(number_format((float) $list->discount_percent, 2), '0'), '.').'%',
            ];
        }

        return ['price' => $base, 'base' => $base, 'source' => $list->name];
    }

    /** Descuento máximo por partida para quien no puede administrar precios. */
    public static function maxDiscount(): float
    {
        return (float) config('minierp.max_discount', 10);
    }
}
