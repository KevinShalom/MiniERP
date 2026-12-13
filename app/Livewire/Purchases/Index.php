<?php

namespace App\Livewire\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\PurchaseOrder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Compras')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('compras.ver');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $open = PurchaseOrder::whereIn('status', [PurchaseStatus::Ordenada, PurchaseStatus::Parcial]);

        return view('livewire.purchases.index', [
            'orders' => PurchaseOrder::query()
                ->when(($ids = auth()->user()->allowedWarehouseIds()) !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
                ->with(['supplier', 'items'])
                ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                    ->where('folio', 'like', "%{$this->search}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$this->search}%"))))
                ->when($this->status, fn ($q) => $q->where('status', $this->status))
                ->latest('id')
                ->paginate(15),
            'statuses' => PurchaseStatus::cases(),
            'openCount' => (clone $open)->count(),
            'openTotal' => (float) (clone $open)->sum('total'),
            'lateCount' => (clone $open)->whereDate('expected_at', '<', today())->count(),
        ]);
    }
}
