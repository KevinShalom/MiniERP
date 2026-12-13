<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\PurchaseStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orden de compra: borrador -> ordenada (folio) -> recepción parcial o total.
 * Cada recepción entra al kardex como "Recepción de compra" y recalcula el costo promedio.
 */
class PurchaseService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array{supplier_id:int, expected_at?:string|null, notes?:string|null}  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function saveDraft(?PurchaseOrder $order, array $data, array $items, ?User $user = null): PurchaseOrder
    {
        if ($order && ! $order->isDraft()) {
            throw new BusinessRuleException('Solo se pueden editar órdenes en borrador.');
        }

        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id'])));

        if ($items === []) {
            throw new BusinessRuleException('La orden debe tener al menos un producto.');
        }

        return DB::transaction(function () use ($order, $data, $items, $user) {
            $supplier = Supplier::findOrFail($data['supplier_id']);

            $order ??= new PurchaseOrder(['user_id' => $user?->id, 'status' => PurchaseStatus::Borrador]);
            $order->fill([
                'supplier_id' => $supplier->id,
                'warehouse_id' => isset($data['warehouse_id']) && $data['warehouse_id'] ? Warehouse::findOrFail($data['warehouse_id'])->id : ($order->warehouse_id ?? Warehouse::default()->id),
                'expected_at' => $data['expected_at'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $order->save();
            $order->items()->delete();

            $products = Product::whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');

            foreach ($items as $row) {
                $product = $products->get($row['product_id']) ?? throw new BusinessRuleException('Producto no encontrado.');
                $quantity = (int) $row['quantity'];

                if ($quantity <= 0) {
                    throw new BusinessRuleException("La cantidad de {$product->sku} debe ser mayor a cero.");
                }

                $unitCost = round((float) ($row['unit_cost'] ?? $product->cost), 2);
                $subtotal = round($quantity * $unitCost, 2);

                $order->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'tax_rate' => $product->tax_rate,
                    'subtotal' => $subtotal,
                    'tax' => round($subtotal * (float) $product->tax_rate, 2),
                ]);
            }

            return $this->recalculate($order);
        });
    }

    public function place(PurchaseOrder $order, ?User $user = null, ?Carbon $at = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $user, $at) {
            $order = PurchaseOrder::lockForUpdate()->with('supplier')->findOrFail($order->id);

            if (! $order->isDraft()) {
                throw new BusinessRuleException('La orden ya fue enviada o cancelada.');
            }

            $at ??= now();
            $order->folio = 'OC-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
            $order->status = PurchaseStatus::Ordenada;
            $order->ordered_at = $at;
            $order->expected_at ??= $at->copy()->addDays($order->supplier->lead_time_days);
            $order->save();

            AuditLog::record($order, 'ordenada', "Orden {$order->folio} enviada a {$order->supplier->name}", $user, at: $at);

            return $order;
        });
    }

    /**
     * @param  array<int|string, int|string|null>  $quantities  id de partida => piezas recibidas
     */
    public function receive(PurchaseOrder $order, array $quantities, ?User $user = null, ?Carbon $at = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $quantities, $user, $at) {
            $order = PurchaseOrder::lockForUpdate()->with(['items.product', 'warehouse', 'supplier'])->findOrFail($order->id);

            if (! $order->status->canReceive()) {
                throw new BusinessRuleException('Solo se reciben órdenes enviadas al proveedor.');
            }

            $received = 0;

            foreach ($order->items as $item) {
                $qty = (int) ($quantities[$item->id] ?? 0);

                if ($qty === 0) {
                    continue;
                }

                if ($qty < 0 || $qty > $item->pending()) {
                    throw new BusinessRuleException("Para {$item->product->sku} quedan {$item->pending()} piezas por recibir.");
                }

                $this->inventory->move(
                    $item->product,
                    MovementType::Compra,
                    $qty,
                    notes: 'Recepción '.$order->folio,
                    user: $user,
                    unitCost: (float) $item->unit_cost,
                    at: $at,
                    purchaseOrder: $order,
                    warehouse: $order->warehouse,
                );

                $item->increment('received_quantity', $qty);
                $received += $qty;
            }

            if ($received === 0) {
                throw new BusinessRuleException('Captura al menos una cantidad recibida.');
            }

            $complete = $order->items->every(fn ($i) => $i->fresh()->pending() === 0);
            $order->status = $complete ? PurchaseStatus::Recibida : PurchaseStatus::Parcial;
            $order->received_at = $complete ? ($at ?? now()) : null;
            // Lo recibido se vuelve deuda con el proveedor; el plazo corre desde la primera recepción.
            // Mismo redondeo por partida que el total de la orden, para que al recibir todo coincidan.
            $order->payable_total = round($order->items->sum(function ($i) {
                $line = round($i->fresh()->received_quantity * (float) $i->unit_cost, 2);

                return $line + round($line * (float) $i->tax_rate, 2);
            }), 2);
            $order->due_date ??= ($at ?? now())->copy()->addDays($order->supplier->payment_days);
            $order->save();

            AuditLog::record($order, 'recibida', "Recepción de {$received} piezas en {$order->folio}".($complete ? ' (completa)' : ' (parcial)'), $user, at: $at);

            return $order;
        });
    }

    public function cancel(PurchaseOrder $order, ?User $user = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $user) {
            $order = PurchaseOrder::lockForUpdate()->with('items')->findOrFail($order->id);

            if (in_array($order->status, [PurchaseStatus::Cancelada, PurchaseStatus::Recibida], true)) {
                throw new BusinessRuleException('La orden ya está '.mb_strtolower($order->status->label()).'.');
            }

            if ($order->items->sum('received_quantity') > 0) {
                throw new BusinessRuleException('No se puede cancelar: la orden ya tiene mercancía recibida.');
            }

            $order->status = PurchaseStatus::Cancelada;
            $order->cancelled_at = now();
            $order->save();

            AuditLog::record($order, 'cancelada', 'Orden '.$order->displayFolio().' cancelada', $user);

            return $order;
        });
    }

    /** Partidas sugeridas para reabastecer: productos activos en o bajo su mínimo. */
    public function suggestedItems(): array
    {
        return Product::active()->lowStock()->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'product_id' => (string) $p->id,
                'quantity' => max($p->min_stock * 2 - $p->stock, 1),
                'unit_cost' => (string) $p->cost,
            ])->all();
    }

    public function recalculate(PurchaseOrder $order): PurchaseOrder
    {
        $items = $order->items()->get();
        $order->subtotal = round($items->sum(fn ($i) => (float) $i->subtotal), 2);
        $order->tax = round($items->sum(fn ($i) => (float) $i->tax), 2);
        $order->total = round((float) $order->subtotal + (float) $order->tax, 2);
        $order->save();

        return $order->refresh();
    }
}
