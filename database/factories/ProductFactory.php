<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $price = fake()->randomFloat(2, 20, 2000);

        return [
            'sku' => strtoupper(fake()->unique()->bothify('???-####')),
            'name' => ucfirst(fake()->words(3, true)),
            'sat_product_key' => '27111602',
            'sat_unit_key' => 'H87',
            'price' => $price,
            'cost' => round($price * 0.6, 2),
            'tax_rate' => 0.16,
            'min_stock' => 5,
        ];
    }

    /** Asigna stock directo (solo para pruebas; en la app el stock cambia vía InventoryService). */
    public function withStock(int $stock, ?Warehouse $warehouse = null): static
    {
        return $this->afterCreating(function (Product $product) use ($stock, $warehouse) {
            $warehouse ??= Warehouse::default();
            $product->stocks()->updateOrCreate(['warehouse_id' => $warehouse->id])->forceFill(['stock' => $stock])->save();
            $product->forceFill(['stock' => $product->stocks()->sum('stock')])->save();
        });
    }
}
