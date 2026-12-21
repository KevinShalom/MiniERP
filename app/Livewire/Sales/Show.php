<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\HasFlashMessages;
use App\Mail\SaleDocumentMail;
use App\Models\BankAccount;
use App\Models\Sale;
use App\Services\AuditLog;
use App\Services\SaleService;
use App\Services\TreasuryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Show extends Component
{
    use HasFlashMessages;

    public Sale $sale;

    public bool $showPayment = false;

    public string $amount = '';

    public string $payment_form = '03';

    public string $paid_at = '';

    public ?string $reference = null;

    public ?string $bank_account_id = null;

    public function mount(Sale $sale): void
    {
        $this->authorize('ventas.ver');

        abort_unless(auth()->user()->canUseWarehouse($sale->warehouse_id), 403);
        $this->sale = $sale;
        $this->flashSuccess = session('sale.success');
    }

    public function confirm(SaleService $service): void
    {
        $this->authorize('ventas.gestionar');
        $this->attempt(function () use ($service) {
            auth()->user()->ensureWarehouse($this->sale->warehouse_id);
            $service->confirm($this->sale, auth()->user());
        }, 'Venta confirmada: se descontó el inventario.');
        $this->sale->refresh();
    }

    public function cancel(SaleService $service): void
    {
        $this->authorize('ventas.gestionar');
        $this->attempt(function () use ($service) {
            auth()->user()->ensureWarehouse($this->sale->warehouse_id);
            $service->cancel($this->sale, auth()->user());
        }, 'Venta cancelada.');
        $this->sale->refresh();
    }

    public function sendByEmail(): void
    {
        $this->authorize('ventas.gestionar');
        $email = $this->sale->customer->email;

        if (! $email) {
            $this->failure('El cliente no tiene correo registrado. Agrégalo en Clientes.');

            return;
        }

        $mail = new SaleDocumentMail($this->sale);
        Mail::to($email)->send($mail);
        AuditLog::record($this->sale, 'enviada', $mail->documentName()." enviada a {$email}");

        $this->success($mail->documentName()." enviada a {$email}.".(config('mail.default') === 'log' ? ' (En local el correo se guarda en storage/logs/laravel.log)' : ''));
    }

    public function openPayment(): void
    {
        $this->authorize('cobranza.gestionar');
        $this->resetValidation();
        $this->amount = number_format($this->sale->balance(), 2, '.', '');
        $this->payment_form = '03';
        $this->paid_at = now()->toDateString();
        $this->reference = null;
        $this->bank_account_id = (string) app(TreasuryService::class)->defaultAccountFor('03')?->id ?: null;
        $this->showPayment = true;
    }

    /** Al cambiar la forma de pago se propone su cuenta: efectivo a caja general, lo demás al banco. */
    public function updatedPaymentForm(): void
    {
        $this->bank_account_id = (string) app(TreasuryService::class)->defaultAccountFor($this->payment_form)?->id ?: null;
    }

    public function registerPayment(SaleService $service): void
    {
        $this->authorize('cobranza.gestionar');
        $this->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_form' => ['required', Rule::in(array_diff(array_keys(config('sat.formas_pago')), ['99']))],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bank_account_id' => ['nullable', 'exists:bank_accounts,id'],
        ], attributes: ['amount' => 'monto', 'paid_at' => 'fecha de pago']);

        $ok = $this->attempt(fn () => $service->registerPayment(
            $this->sale,
            (float) $this->amount,
            $this->payment_form,
            Carbon::parse($this->paid_at),
            $this->reference,
            auth()->user(),
            $this->bank_account_id ? BankAccount::find($this->bank_account_id) : null,
        ), 'Pago registrado.');

        if ($ok) {
            $this->showPayment = false;
        }

        $this->sale->refresh();
    }

    public function render()
    {
        $this->sale->load(['customer', 'user', 'warehouse', 'items.product', 'payments.user', 'creditNotes.items']);

        return view('livewire.sales.show')->title($this->sale->displayFolio());
    }
}
