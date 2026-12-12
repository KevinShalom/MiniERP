<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Único punto por donde cambia el stock. Cada cambio deja un registro en el kardex
 * (stock_movements) con el saldo resultante, dentro de una transacción con bloqueo
 * de fila para evitar condiciones de carrera.
 */
class InventoryService
{
    public function entry(Product $product, int $quantity, ?float $unitCost = null, ?string $notes = null, ?User $user = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->move($product, MovementType::Entrada, $quantity, $notes, $user, unitCost: $unitCost);
    }

    public function exit(Product $product, int $quantity, ?string $notes = null, ?User $user = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->move($product, MovementType::Salida, -$quantity, $notes, $user);
    }

    /** Ajuste por conteo físico: deja el stock exactamente en $countedStock. */
    public function adjustTo(Product $product, int $countedStock, ?string $notes = null, ?User $user = null): StockMovement
    {
        if ($countedStock < 0) {
            throw new BusinessRuleException('El conteo físico no puede ser negativo.');
        }

        $delta = $countedStock - $product->fresh()->stock;

        if ($delta === 0) {
            throw new BusinessRuleException('El conteo coincide con el stock actual, no hay nada que ajustar.');
        }

        return $this->move($product, MovementType::Ajuste, $delta, $notes, $user);
    }

    public function move(
        Product $product,
        MovementType $type,
        int $delta,
        ?string $notes = null,
        ?User $user = null,
        ?Sale $sale = null,
        ?float $unitCost = null,
        ?Carbon $at = null,
        ?PurchaseOrder $purchaseOrder = null,
    ): StockMovement {
        return DB::transaction(function () use ($product, $type, $delta, $notes, $user, $sale, $unitCost, $at, $purchaseOrder) {
            /** @var Product $locked */
            $locked = Product::withTrashed()->lockForUpdate()->findOrFail($product->id);

            $newStock = $locked->stock + $delta;

            if ($newStock < 0) {
                throw new BusinessRuleException(
                    "Stock insuficiente para {$locked->sku} ({$locked->name}): hay {$locked->stock} y se requieren ".abs($delta).'.'
                );
            }

            // Costo promedio ponderado en entradas con costo.
            if (in_array($type, [MovementType::Entrada, MovementType::Compra], true) && $unitCost !== null && $newStock > 0) {
                $locked->cost = round(
                    (($locked->stock * (float) $locked->cost) + ($delta * $unitCost)) / $newStock,
                    2
                );
            }

            $locked->stock = $newStock;
            $locked->save();

            $product->setRawAttributes($locked->getAttributes(), true);

            $movement = new StockMovement([
                'product_id' => $locked->id,
                'user_id' => $user?->id,
                'sale_id' => $sale?->id,
                'purchase_order_id' => $purchaseOrder?->id,
                'type' => $type,
                'quantity' => $delta,
                'stock_after' => $newStock,
                'unit_cost' => $unitCost ?? $locked->cost,
                'notes' => $notes,
            ]);

            if ($at) {
                $movement->created_at = $at;
                $movement->updated_at = $at;
            }

            $movement->save();

            return $movement;
        });
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('La cantidad debe ser mayor a cero.');
        }
    }
}
