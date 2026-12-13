<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Único punto por donde cambia el stock. Cada cambio:
 *  - bloquea la fila del producto y la de su existencia en el almacén (lockForUpdate),
 *  - valida que el almacén no quede en negativo,
 *  - actualiza la existencia del almacén y el total del producto,
 *  - deja un registro en el kardex con ambos saldos.
 * El costo promedio es por producto (igual en todos los almacenes).
 */
class InventoryService
{
    public function entry(Product $product, int $quantity, ?float $unitCost = null, ?string $notes = null, ?User $user = null, ?Warehouse $warehouse = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->move($product, MovementType::Entrada, $quantity, $notes, $user, unitCost: $unitCost, warehouse: $warehouse);
    }

    public function exit(Product $product, int $quantity, ?string $notes = null, ?User $user = null, ?Warehouse $warehouse = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->move($product, MovementType::Salida, -$quantity, $notes, $user, warehouse: $warehouse);
    }

    /** Ajuste por conteo físico: deja el stock del almacén exactamente en $countedStock. */
    public function adjustTo(Product $product, int $countedStock, ?string $notes = null, ?User $user = null, ?Warehouse $warehouse = null): StockMovement
    {
        if ($countedStock < 0) {
            throw new BusinessRuleException('El conteo físico no puede ser negativo.');
        }

        $warehouse ??= Warehouse::default();
        $delta = $countedStock - $this->stockOf($product, $warehouse);

        if ($delta === 0) {
            throw new BusinessRuleException('El conteo coincide con el stock actual, no hay nada que ajustar.');
        }

        return $this->move($product, MovementType::Ajuste, $delta, $notes, $user, warehouse: $warehouse);
    }

    public function stockOf(Product $product, Warehouse $warehouse): int
    {
        return (int) ProductStock::where('product_id', $product->id)->where('warehouse_id', $warehouse->id)->value('stock');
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
        ?Warehouse $warehouse = null,
        ?Transfer $transfer = null,
    ): StockMovement {
        $warehouse ??= Warehouse::default();

        return DB::transaction(function () use ($product, $type, $delta, $notes, $user, $sale, $unitCost, $at, $purchaseOrder, $warehouse, $transfer) {
            // Siempre en el mismo orden (producto y luego existencia) para evitar bloqueos cruzados.
            /** @var Product $locked */
            $locked = Product::withTrashed()->lockForUpdate()->findOrFail($product->id);

            ProductStock::firstOrCreate(['product_id' => $locked->id, 'warehouse_id' => $warehouse->id]);
            /** @var ProductStock $stock */
            $stock = ProductStock::lockForUpdate()
                ->where('product_id', $locked->id)->where('warehouse_id', $warehouse->id)->firstOrFail();

            $newWarehouseStock = $stock->stock + $delta;

            if ($newWarehouseStock < 0) {
                throw new BusinessRuleException(
                    "Stock insuficiente para {$locked->sku} ({$locked->name}) en {$warehouse->name}: hay {$stock->stock} y se requieren ".abs($delta).'.'
                );
            }

            $newTotal = $locked->stock + $delta;

            // Costo promedio ponderado en entradas con costo (sobre el total de todos los almacenes).
            if (in_array($type, [MovementType::Entrada, MovementType::Compra, MovementType::Devolucion], true) && $unitCost !== null && $newTotal > 0) {
                $locked->cost = round((($locked->stock * (float) $locked->cost) + ($delta * $unitCost)) / $newTotal, 2);
            }

            $stock->stock = $newWarehouseStock;
            $stock->save();

            $locked->stock = $newTotal;
            $locked->save();

            $product->setRawAttributes($locked->getAttributes(), true);

            $movement = new StockMovement([
                'product_id' => $locked->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => $user?->id,
                'sale_id' => $sale?->id,
                'purchase_order_id' => $purchaseOrder?->id,
                'transfer_id' => $transfer?->id,
                'type' => $type,
                'quantity' => $delta,
                'stock_after' => $newWarehouseStock,
                'total_after' => $newTotal,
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
