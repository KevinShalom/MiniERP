<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\BankAccount;
use App\Models\PurchaseOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas por pagar: pagos a proveedores sobre lo que ya se recibió.
 * No se le puede pagar a un proveedor más de lo que se le debe.
 */
class PayablesService
{
    public function registerPayment(
        PurchaseOrder $order,
        float $amount,
        string $paymentForm,
        ?Carbon $paidAt = null,
        ?string $reference = null,
        ?User $user = null,
        ?string $supplierInvoice = null,
        ?BankAccount $account = null,
    ): SupplierPayment {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new BusinessRuleException('El monto del pago debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($order, $amount, $paymentForm, $paidAt, $reference, $user, $supplierInvoice, $account) {
            $order = PurchaseOrder::lockForUpdate()->with('supplier')->findOrFail($order->id);
            $balance = $order->payableBalance();

            if ((float) $order->payable_total <= 0) {
                throw new BusinessRuleException('Esta orden aún no tiene mercancía recibida: no hay nada que pagar.');
            }

            if ($balance <= 0) {
                throw new BusinessRuleException("La orden {$order->folio} ya está pagada.");
            }

            if ($amount > $balance + 0.005) {
                throw new BusinessRuleException('El pago excede el saldo de $'.number_format($balance, 2)." de {$order->folio}.");
            }

            $paidAt ??= now();

            $payment = $order->payments()->create([
                'supplier_id' => $order->supplier_id,
                'user_id' => $user?->id,
                'amount' => $amount,
                'payment_form' => $paymentForm,
                'paid_at' => $paidAt,
                'reference' => $reference,
            ]);

            // El pago sale de la cuenta elegida o de la que corresponde a la forma de pago.
            $account ??= app(TreasuryService::class)->defaultAccountFor($paymentForm);
            if ($account) {
                $payment->forceFill(['bank_account_id' => $account->id])->save();
                app(TreasuryService::class)->record($account, 'egreso', $amount, $paidAt, 'pago_proveedor',
                    "Pago {$order->folio} · {$order->supplier->name}", $reference, $user, $payment);
            }

            $order->paid_total = round((float) $order->paid_total + $amount, 2);
            if ($supplierInvoice) {
                $order->supplier_invoice = $supplierInvoice;
            }
            $order->save();

            $remaining = $order->payableBalance();
            AuditLog::record($order, 'pago', 'Pago de $'.number_format($amount, 2)." a {$order->supplier->name} ({$order->folio})".($remaining > 0 ? ', saldo $'.number_format($remaining, 2) : ', liquidada'), $user, ['forma' => $paymentForm, 'referencia' => $reference], $paidAt, 'cuentas-por-pagar');

            return $payment;
        });
    }
}
