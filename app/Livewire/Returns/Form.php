<?php

namespace App\Livewire\Returns;

use App\Enums\SaleStatus;
use App\Livewire\Concerns\HasFlashMessages;
use App\Models\CreditNote;
use App\Models\Sale;
use App\Services\CashRegisterService;
use App\Services\ReturnService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Devolución parcial de una venta: elige piezas, motivo y si regresan al almacén. */
#[Layout('components.layouts.app')]
class Form extends Component
{
    use HasFlashMessages;

    public Sale $sale;

    /** @var array<int, array{quantity:int|string|null, restock:bool}> */
    public array $lines = [];

    public string $reason = 'devolucion';

    public string $refund_form = '01';

    public ?string $notes = null;

    public function mount(Sale $sale): void
    {
        $this->authorize('devoluciones.gestionar');
        abort_unless(auth()->user()->canUseWarehouse($sale->warehouse_id), 403);
        abort_unless($sale->status === SaleStatus::Confirmada, 404);

        $this->sale = $sale->load(['items.product', 'customer', 'warehouse']);
        $this->lines = $sale->items->mapWithKeys(fn ($i) => [$i->id => ['quantity' => 0, 'restock' => true]])->all();
    }

    /** Devuelve todo lo que queda pendiente de devolver. */
    public function returnAll(): void
    {
        foreach ($this->sale->items as $item) {
            $this->lines[$item->id]['quantity'] = $item->returnable();
        }
    }

    /** @return array{subtotal: float, tax: float, total: float, applied: float, refunded: float, pieces: int} */
    public function preview(): array
    {
        $subtotal = $tax = 0.0;
        $pieces = 0;

        foreach ($this->sale->items as $item) {
            $qty = max(0, min((int) ($this->lines[$item->id]['quantity'] ?? 0), $item->returnable()));
            $gross = round($qty * (float) $item->unit_price, 2);
            $line = round($gross - round($gross * (float) $item->discount_percent / 100, 2), 2);
            $subtotal += $line;
            $tax += round($line * (float) $item->tax_rate, 2);
            $pieces += $qty;
        }

        $total = round($subtotal + $tax, 2);
        $applied = min($total, $this->sale->balance());

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => $total, 'applied' => $applied, 'refunded' => round($total - $applied, 2), 'pieces' => $pieces];
    }

    public function save(ReturnService $service): void
    {
        $this->authorize('devoluciones.gestionar');
        $this->validate([
            'lines.*.quantity' => ['nullable', 'integer', 'min:0'],
            'lines.*.restock' => ['boolean'],
            'reason' => ['required', Rule::in(array_keys(CreditNote::REASONS))],
            'refund_form' => ['required', Rule::in(ReturnService::REFUND_FORMS)],
            'notes' => ['nullable', 'string', 'max:500'],
        ], attributes: ['lines.*.quantity' => 'cantidad', 'reason' => 'motivo', 'refund_form' => 'forma de reembolso']);

        $note = null;
        $ok = $this->attempt(function () use ($service, &$note) {
            auth()->user()->ensureWarehouse($this->sale->warehouse_id);
            // Si reembolsa en efectivo y tiene su caja abierta en esa tienda, el dinero sale de ahí.
            $note = $service->create($this->sale, $this->lines, $this->reason, $this->refund_form, $this->notes, auth()->user(),
                cashSession: app(CashRegisterService::class)->currentFor(auth()->user()));
        });

        if ($ok && $note) {
            session()->flash('sale.success', "Nota de crédito {$note->folio} emitida por $".number_format((float) $note->total, 2)
                .((float) $note->refunded_total > 0 ? ' · reembolsar $'.number_format((float) $note->refunded_total, 2).' al cliente' : ' · aplicada al saldo de la venta').'.');
            $this->redirectRoute('sales.show', $this->sale, navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.returns.form', ['preview' => $this->preview()])
            ->title('Devolución de '.$this->sale->folio);
    }
}
