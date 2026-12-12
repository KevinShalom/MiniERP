<?php

namespace App\Livewire\Sales;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Support\Carbon;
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

    public function mount(Sale $sale): void
    {
        $this->sale = $sale;
        $this->flashSuccess = session('sale.success');
    }

    public function confirm(SaleService $service): void
    {
        $this->attempt(fn () => $service->confirm($this->sale, auth()->user()), 'Venta confirmada: se descontó el inventario.');
        $this->sale->refresh();
    }

    public function cancel(SaleService $service): void
    {
        $this->attempt(fn () => $service->cancel($this->sale, auth()->user()), 'Venta cancelada.');
        $this->sale->refresh();
    }

    public function openPayment(): void
    {
        $this->resetValidation();
        $this->amount = number_format($this->sale->balance(), 2, '.', '');
        $this->payment_form = '03';
        $this->paid_at = now()->toDateString();
        $this->reference = null;
        $this->showPayment = true;
    }

    public function registerPayment(SaleService $service): void
    {
        $this->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_form' => ['required', Rule::in(array_diff(array_keys(config('sat.formas_pago')), ['99']))],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], attributes: ['amount' => 'monto', 'paid_at' => 'fecha de pago']);

        $ok = $this->attempt(fn () => $service->registerPayment(
            $this->sale,
            (float) $this->amount,
            $this->payment_form,
            Carbon::parse($this->paid_at),
            $this->reference,
            auth()->user(),
        ), 'Pago registrado.');

        if ($ok) {
            $this->showPayment = false;
        }

        $this->sale->refresh();
    }

    public function render()
    {
        $this->sale->load(['customer', 'user', 'items.product', 'payments.user']);

        return view('livewire.sales.show')->title($this->sale->displayFolio());
    }
}
