<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\SaleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Devoluciones parciales de una venta confirmada.
 *
 * Genera una nota de crédito (CFDI tipo E) por lo devuelto, regresa al almacén
 * lo que está en buen estado y aplica el importe primero al saldo pendiente de
 * la venta; lo que sobre se le reembolsa al cliente.
 */
class ReturnService
{
    public const REFUND_FORMS = ['01', '03', '04', '28'];

    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array<int|string, array{quantity:int|string|null, restock?:bool}>  $lines  id de partida => cantidad y si regresa al inventario
     */
    public function create(Sale $sale, array $lines, string $reason, ?string $refundForm = null, ?string $notes = null, ?User $user = null, ?Carbon $at = null, ?CashSession $cashSession = null): CreditNote
    {
        if (! array_key_exists($reason, CreditNote::REASONS)) {
            throw new BusinessRuleException('Elige el motivo de la devolución.');
        }

        return DB::transaction(function () use ($sale, $lines, $reason, $refundForm, $notes, $user, $at, $cashSession) {
            $sale = Sale::lockForUpdate()->with(['items.product', 'warehouse', 'customer'])->findOrFail($sale->id);

            if ($sale->status !== SaleStatus::Confirmada) {
                throw new BusinessRuleException('Solo se pueden devolver productos de ventas confirmadas.');
            }

            $rows = [];
            foreach ($sale->items as $item) {
                $qty = (int) ($lines[$item->id]['quantity'] ?? 0);

                if ($qty === 0) {
                    continue;
                }

                if ($qty < 0 || $qty > $item->returnable()) {
                    throw new BusinessRuleException("De {$item->product->sku} se pueden devolver como máximo {$item->returnable()} piezas.");
                }

                // Se devuelve al precio con el descuento que tuvo la partida.
                $gross = round($qty * (float) $item->unit_price, 2);
                $discount = round($gross * (float) $item->discount_percent / 100, 2);
                $subtotal = round($gross - $discount, 2);
                $rows[] = [$item, $qty, $subtotal, round($subtotal * (float) $item->tax_rate, 2), (bool) ($lines[$item->id]['restock'] ?? true), $discount];
            }

            if ($rows === []) {
                throw new BusinessRuleException('Captura al menos una pieza a devolver.');
            }

            $subtotal = round(array_sum(array_column($rows, 2)), 2);
            $tax = round(array_sum(array_column($rows, 3)), 2);
            $total = round($subtotal + $tax, 2);
            $applied = min($total, $sale->balance());
            $refunded = round($total - $applied, 2);

            if ($refunded > 0 && ! in_array($refundForm, self::REFUND_FORMS, true)) {
                throw new BusinessRuleException('La venta ya está pagada: indica cómo se le reembolsan $'.number_format($refunded, 2).' al cliente.');
            }

            $at ??= now();
            $note = CreditNote::create([
                'folio' => 'NC-PENDIENTE-'.Str::random(6),
                'uuid' => (string) Str::uuid(),
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'warehouse_id' => $sale->warehouse_id,
                'user_id' => $user?->id,
                'reason' => $reason,
                'notes' => $notes,
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
                'applied_total' => $applied,
                'refunded_total' => $refunded,
                'refund_form' => $refunded > 0 ? $refundForm : null,
                // Un reembolso en efectivo sale de la caja abierta del mismo almacén.
                'cash_session_id' => $refunded > 0 && $refundForm === '01' && $cashSession?->isOpen() && $cashSession->warehouse_id === $sale->warehouse_id ? $cashSession->id : null,
                'issued_at' => $at,
            ]);
            $note->folio = 'NC-'.str_pad((string) $note->id, 6, '0', STR_PAD_LEFT);
            $note->save();

            foreach ($rows as [$item, $qty, $lineSubtotal, $lineTax, $restock, $lineDiscount]) {
                $note->items()->create([
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'quantity' => $qty,
                    'unit_price' => $item->unit_price,
                    'discount' => $lineDiscount,
                    'unit_cost' => $item->unit_cost,
                    'tax_rate' => $item->tax_rate,
                    'subtotal' => $lineSubtotal,
                    'tax' => $lineTax,
                    'restock' => $restock,
                ]);

                $item->increment('returned_quantity', $qty);

                // Lo dañado no regresa a la venta: queda registrado en la nota pero no en el almacén.
                if ($restock) {
                    $this->inventory->move(
                        $item->product,
                        MovementType::Devolucion,
                        $qty,
                        notes: "Devolución {$note->folio} de {$sale->folio}",
                        user: $user,
                        sale: $sale,
                        unitCost: $item->unit_cost !== null ? (float) $item->unit_cost : null,
                        at: $at,
                        warehouse: $sale->warehouse,
                    );
                }
            }

            $sale->credited_total = round((float) $sale->credited_total + $applied, 2);
            $sale->save();

            // Reembolso que no salió de una caja abierta: sale de caja general o del banco.
            if ($refunded > 0 && $note->cash_session_id === null && ($account = app(TreasuryService::class)->defaultAccountFor((string) $refundForm))) {
                app(TreasuryService::class)->record($account, 'egreso', $refunded, $at, 'reembolso', "Reembolso {$note->folio} · {$sale->customer->name}", user: $user, source: $note);
            }

            AuditLog::record($note, 'creado', "Nota de crédito {$note->folio} por \$".number_format($total, 2)." sobre {$sale->folio}"
                .($refunded > 0 ? ' (reembolso $'.number_format($refunded, 2).')' : ''), $user, ['motivo' => $reason], $at);

            return $note->load('items');
        });
    }
}
