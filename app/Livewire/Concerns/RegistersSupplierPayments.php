<?php

namespace App\Livewire\Concerns;

use App\Models\BankAccount;
use App\Models\PurchaseOrder;
use App\Services\PayablesService;
use App\Services\TreasuryService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Modal de pago a proveedor, compartido por Cuentas por pagar y el detalle de la orden. */
trait RegistersSupplierPayments
{
    public bool $showSupplierPayment = false;

    public ?int $payOrderId = null;

    public string $payAmount = '';

    public string $payForm = '03';

    public string $payDate = '';

    public ?string $payReference = null;

    public ?string $paySupplierInvoice = null;

    public ?string $payAccount = null;

    public function updatedPayForm(): void
    {
        $this->payAccount = (string) app(TreasuryService::class)->defaultAccountFor($this->payForm)?->id ?: null;
    }

    public function openSupplierPayment(int $orderId): void
    {
        $this->authorize('pagos.gestionar');
        $order = PurchaseOrder::findOrFail($orderId);

        $this->resetValidation();
        $this->payOrderId = $order->id;
        $this->payAmount = number_format($order->payableBalance(), 2, '.', '');
        $this->payForm = '03';
        $this->payDate = now()->toDateString();
        $this->payReference = null;
        $this->paySupplierInvoice = $order->supplier_invoice;
        $this->payAccount = (string) app(TreasuryService::class)->defaultAccountFor('03')?->id ?: null;
        $this->showSupplierPayment = true;
    }

    public function registerSupplierPayment(PayablesService $service): void
    {
        $this->authorize('pagos.gestionar');
        $this->validate([
            'payOrderId' => ['required', 'exists:purchase_orders,id'],
            'payAmount' => ['required', 'numeric', 'gt:0'],
            'payForm' => ['required', Rule::in(array_diff(array_keys(config('sat.formas_pago')), ['99']))],
            'payDate' => ['required', 'date', 'before_or_equal:today'],
            'payReference' => ['nullable', 'string', 'max:100'],
            'paySupplierInvoice' => ['nullable', 'string', 'max:40'],
            'payAccount' => ['nullable', 'exists:bank_accounts,id'],
        ], attributes: ['payAmount' => 'monto', 'payDate' => 'fecha de pago', 'paySupplierInvoice' => 'factura del proveedor']);

        $order = PurchaseOrder::findOrFail($this->payOrderId);

        $ok = $this->attempt(fn () => $service->registerPayment(
            $order,
            (float) $this->payAmount,
            $this->payForm,
            Carbon::parse($this->payDate),
            $this->payReference,
            auth()->user(),
            $this->paySupplierInvoice ?: null,
            $this->payAccount ? BankAccount::find($this->payAccount) : null,
        ), 'Pago a proveedor registrado en '.$order->folio.'.');

        if ($ok) {
            $this->showSupplierPayment = false;
        }
    }
}
