<?php

namespace App\Livewire\Purchases;

use App\Livewire\Concerns\HasFlashMessages;
use App\Livewire\Concerns\RegistersSupplierPayments;
use App\Models\PurchaseOrder;
use App\Services\PurchaseService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Show extends Component
{
    use HasFlashMessages, RegistersSupplierPayments;

    public PurchaseOrder $order;

    public bool $showReceive = false;

    /** @var array<int, int|string> id de partida => piezas a recibir */
    public array $receive = [];

    public function mount(PurchaseOrder $order): void
    {
        $this->authorize('compras.ver');
        abort_unless(auth()->user()->canUseWarehouse($order->warehouse_id), 403);

        $this->order = $order;
        $this->flashSuccess = session('purchase.success');
    }

    public function place(PurchaseService $service): void
    {
        $this->authorize('compras.gestionar');
        $this->attempt(fn () => $service->place($this->order, auth()->user()), 'Orden enviada al proveedor.');
        $this->order->refresh();
    }

    public function cancel(PurchaseService $service): void
    {
        $this->authorize('compras.gestionar');
        $this->attempt(fn () => $service->cancel($this->order, auth()->user()), 'Orden cancelada.');
        $this->order->refresh();
    }

    public function openReceive(): void
    {
        $this->authorize('compras.gestionar');
        $this->resetValidation();
        // Propone recibir todo lo pendiente; el usuario ajusta si llegó incompleto.
        $this->receive = $this->order->items->mapWithKeys(fn ($i) => [$i->id => $i->pending()])->all();
        $this->showReceive = true;
    }

    public function confirmReceive(PurchaseService $service): void
    {
        $this->authorize('compras.gestionar');
        $this->validate(['receive.*' => ['nullable', 'integer', 'min:0']], attributes: ['receive.*' => 'cantidad']);

        $ok = $this->attempt(
            function () use ($service) {
                auth()->user()->ensureWarehouse($this->order->warehouse_id);
                $service->receive($this->order, $this->receive, auth()->user());
            },
            'Mercancía recibida: el inventario y el costo promedio se actualizaron.'
        );

        if ($ok) {
            $this->showReceive = false;
        }

        $this->order->refresh();
    }

    public function render()
    {
        $this->order->refresh()->load(['supplier', 'user', 'warehouse', 'items.product', 'movements.user', 'payments']);

        return view('livewire.purchases.show')->title($this->order->displayFolio());
    }
}
