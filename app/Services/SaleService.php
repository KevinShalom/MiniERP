<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\SaleStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Flujo de una venta: borrador -> confirmada (descuenta stock y asigna folio)
 * -> pagos parciales o totales. Una venta confirmada sin pagos se puede cancelar
 * y regresa el stock.
 */
class SaleService
{
    public function __construct(private InventoryService $inventory, private PriceResolver $prices, private TreasuryService $treasury) {}

    /**
     * @param  array{customer_id:int, issued_at?:string, payment_method?:string, payment_form?:string, notes?:string|null}  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function saveDraft(?Sale $sale, array $data, array $items, ?User $user = null): Sale
    {
        if ($sale && ! $sale->isDraft()) {
            throw new BusinessRuleException('Solo se pueden editar ventas en borrador.');
        }

        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id'])));

        if ($items === []) {
            throw new BusinessRuleException('La venta debe tener al menos un producto.');
        }

        return DB::transaction(function () use ($sale, $data, $items, $user) {
            $customer = Customer::findOrFail($data['customer_id']);
            $issuedAt = Carbon::parse($data['issued_at'] ?? now());

            $sale ??= new Sale(['user_id' => $user?->id, 'status' => SaleStatus::Borrador]);
            $sale->fill([
                'customer_id' => $customer->id,
                'warehouse_id' => isset($data['warehouse_id']) && $data['warehouse_id'] ? Warehouse::findOrFail($data['warehouse_id'])->id : ($sale->warehouse_id ?? Warehouse::default()->id),
                'issued_at' => $issuedAt,
                'due_date' => $issuedAt->copy()->addDays($customer->credit_days),
                'payment_method' => $data['payment_method'] ?? ($customer->credit_days > 0 ? 'PPD' : 'PUE'),
                'payment_form' => $data['payment_form'] ?? ($customer->credit_days > 0 ? '99' : '01'),
                'notes' => $data['notes'] ?? null,
            ]);
            $sale->save();

            $sale->items()->delete();

            $products = Product::whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
            $customer->loadMissing('priceList');
            // Sin el permiso de precios no se puede teclear otro precio y el descuento tiene tope.
            $canSetPrices = $user === null || $user->can('precios.gestionar');
            $maxDiscount = $canSetPrices ? 100.0 : PriceResolver::maxDiscount();

            foreach ($items as $row) {
                $product = $products->get($row['product_id']) ?? throw new BusinessRuleException('Producto no encontrado.');
                $quantity = (int) $row['quantity'];

                if ($quantity <= 0) {
                    throw new BusinessRuleException("La cantidad de {$product->sku} debe ser mayor a cero.");
                }

                $resolved = $this->prices->resolve($product, $customer, $quantity);
                $unitPrice = $canSetPrices && isset($row['unit_price']) && $row['unit_price'] !== '' ? round((float) $row['unit_price'], 2) : $resolved['price'];
                $discountPercent = round((float) ($row['discount_percent'] ?? 0), 2);

                if ($discountPercent < 0 || $discountPercent > $maxDiscount) {
                    throw new BusinessRuleException("El descuento de {$product->sku} debe estar entre 0% y ".rtrim(rtrim(number_format($maxDiscount, 2), '0'), '.').'%.');
                }

                if ($unitPrice <= 0) {
                    throw new BusinessRuleException("El precio de {$product->sku} debe ser mayor a cero.");
                }

                // Importe bruto, descuento de la partida y base del IVA, como los pide el CFDI.
                $gross = round($quantity * $unitPrice, 2);
                $discount = round($gross * $discountPercent / 100, 2);
                $subtotal = round($gross - $discount, 2);
                $tax = round($subtotal * (float) $product->tax_rate, 2);

                $sale->items()->create([
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'list_price' => $resolved['base'],
                    'discount_percent' => $discountPercent,
                    'discount' => $discount,
                    'tax_rate' => $product->tax_rate,
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'total' => $subtotal + $tax,
                ]);
            }

            return $this->recalculate($sale);
        });
    }

    public function confirm(Sale $sale, ?User $user = null, ?Carbon $at = null): Sale
    {
        return DB::transaction(function () use ($sale, $user, $at) {
            $sale = Sale::lockForUpdate()->with(['items.product', 'warehouse'])->findOrFail($sale->id);

            if (! $sale->isDraft()) {
                throw new BusinessRuleException('La venta ya fue confirmada o cancelada.');
            }

            if ($sale->items->isEmpty()) {
                throw new BusinessRuleException('La venta no tiene productos.');
            }

            foreach ($sale->items as $item) {
                // Se guarda el costo vigente para calcular el margen real de la venta.
                $item->update(['unit_cost' => $item->product->cost]);

                $this->inventory->move(
                    $item->product,
                    MovementType::Venta,
                    -$item->quantity,
                    notes: 'Venta '.config('minierp.folio_prefix').str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT),
                    user: $user,
                    sale: $sale,
                    at: $at,
                    warehouse: $sale->warehouse,
                );
            }

            $sale->folio = config('minierp.folio_prefix').str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT);
            $sale->uuid = (string) Str::uuid();
            $sale->status = SaleStatus::Confirmada;
            $sale->confirmed_at = $at ?? now();
            $sale->save();

            AuditLog::record($sale, 'confirmada', "Venta {$sale->folio} confirmada por \$".number_format((float) $sale->total, 2), $user, at: $at);

            return $sale;
        });
    }

    public function cancel(Sale $sale, ?User $user = null): Sale
    {
        return DB::transaction(function () use ($sale, $user) {
            $sale = Sale::lockForUpdate()->with(['items.product', 'warehouse'])->findOrFail($sale->id);

            if ($sale->status === SaleStatus::Cancelada) {
                throw new BusinessRuleException('La venta ya está cancelada.');
            }

            if ((float) $sale->paid_total > 0) {
                throw new BusinessRuleException('No se puede cancelar una venta con pagos registrados.');
            }

            if ($sale->creditNotes()->exists()) {
                throw new BusinessRuleException('No se puede cancelar: la venta tiene notas de crédito. Registra una devolución por lo que falte.');
            }

            if ($sale->status === SaleStatus::Confirmada) {
                foreach ($sale->items as $item) {
                    $this->inventory->move(
                        $item->product,
                        MovementType::Cancelacion,
                        $item->quantity,
                        notes: 'Cancelación '.$sale->folio,
                        user: $user,
                        sale: $sale,
                        warehouse: $sale->warehouse,
                    );
                }
            }

            $sale->status = SaleStatus::Cancelada;
            $sale->cancelled_at = now();
            $sale->save();

            AuditLog::record($sale, 'cancelada', 'Venta '.$sale->displayFolio().' cancelada', $user);

            return $sale;
        });
    }

    /**
     * @param  bool  $toTreasury  false en ventas de mostrador: ese dinero entra a bancos con el corte de caja.
     */
    public function registerPayment(Sale $sale, float $amount, string $paymentForm, ?Carbon $paidAt = null, ?string $reference = null, ?User $user = null, ?BankAccount $account = null, bool $toTreasury = true): Payment
    {
        return DB::transaction(function () use ($sale, $amount, $paymentForm, $paidAt, $reference, $user, $account, $toTreasury) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);
            $amount = round($amount, 2);

            if ($sale->status !== SaleStatus::Confirmada) {
                throw new BusinessRuleException('Solo se pueden registrar pagos de ventas confirmadas.');
            }

            if ($amount <= 0) {
                throw new BusinessRuleException('El monto debe ser mayor a cero.');
            }

            if ($amount > $sale->balance()) {
                throw new BusinessRuleException('El pago ($'.number_format($amount, 2).') excede el saldo pendiente ($'.number_format($sale->balance(), 2).').');
            }

            $payment = $sale->payments()->create([
                'user_id' => $user?->id,
                'amount' => $amount,
                'payment_form' => $paymentForm,
                'paid_at' => $paidAt ?? now(),
                'reference' => $reference,
            ]);

            $sale->paid_total = round((float) $sale->paid_total + $amount, 2);
            $sale->save();

            // El cobro entra a la cuenta elegida o, si no se eligió, a la de esa forma de pago.
            $account = $toTreasury ? ($account ?? $this->treasury->defaultAccountFor($paymentForm)) : null;
            if ($account) {
                $payment->forceFill(['bank_account_id' => $account->id])->save();
                $this->treasury->record($account, 'ingreso', $amount, $payment->paid_at, 'cobro_cliente',
                    "Cobro {$sale->folio} · {$sale->customer->name}", $reference, $user, $payment);
            }

            AuditLog::record($sale, 'pago', 'Pago de $'.number_format($amount, 2)." en {$sale->folio}", $user, ['payment_id' => $payment->id], $paidAt?->copy()->setTime(12, 0));

            return $payment;
        });
    }

    public function recalculate(Sale $sale): Sale
    {
        $items = $sale->items()->get();

        $sale->subtotal = round($items->sum(fn ($i) => (float) $i->subtotal), 2);
        $sale->discount = round($items->sum(fn ($i) => (float) $i->discount), 2);
        $sale->tax = round($items->sum(fn ($i) => (float) $i->tax), 2);
        $sale->total = round((float) $sale->subtotal + (float) $sale->tax, 2);
        $sale->save();

        return $sale->refresh();
    }
}
