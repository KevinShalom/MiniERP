<?php

namespace App\Livewire\Transfers;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\Transfer;
use App\Services\TransferService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Show extends Component
{
    use HasFlashMessages;

    public Transfer $transfer;

    public function mount(Transfer $transfer): void
    {
        $this->authorize('inventario.ver');
        abort_unless(auth()->user()->canUseWarehouse($transfer->from_warehouse_id) || auth()->user()->canUseWarehouse($transfer->to_warehouse_id), 403);
        $this->transfer = $transfer;
        $this->flashSuccess = session('transfer.success');
    }

    public function send(TransferService $service): void
    {
        $this->authorize('inventario.gestionar');
        $this->attempt(function () use ($service) {
            auth()->user()->ensureWarehouse($this->transfer->from_warehouse_id);
            $service->send($this->transfer, auth()->user());
        }, 'Traspaso enviado: la mercancía salió del origen.');
        $this->transfer->refresh();
    }

    public function receive(TransferService $service): void
    {
        $this->authorize('inventario.gestionar');
        $this->attempt(function () use ($service) {
            auth()->user()->ensureWarehouse($this->transfer->to_warehouse_id);
            $service->receive($this->transfer, auth()->user());
        }, 'Traspaso recibido: la mercancía ya está en el destino.');
        $this->transfer->refresh();
    }

    public function cancel(TransferService $service): void
    {
        $this->authorize('inventario.gestionar');
        $this->attempt(function () use ($service) {
            auth()->user()->ensureWarehouse($this->transfer->from_warehouse_id);
            $service->cancel($this->transfer, auth()->user());
        }, 'Traspaso cancelado.');
        $this->transfer->refresh();
    }

    public function render()
    {
        $this->transfer->load(['fromWarehouse', 'toWarehouse', 'user', 'items.product', 'movements.warehouse', 'movements.user']);

        return view('livewire.transfers.show')->title($this->transfer->displayFolio());
    }
}
