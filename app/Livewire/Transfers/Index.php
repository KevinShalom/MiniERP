<?php

namespace App\Livewire\Transfers;

use App\Enums\TransferStatus;
use App\Models\Transfer;
use App\Models\Warehouse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Traspasos')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $warehouse = '';

    public function mount(): void
    {
        $this->authorize('inventario.ver');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        return view('livewire.transfers.index', [
            'transfers' => Transfer::query()
                ->when(($ids = auth()->user()->allowedWarehouseIds()) !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('from_warehouse_id', $ids)->orWhereIn('to_warehouse_id', $ids)))
                ->with(['fromWarehouse', 'toWarehouse', 'items'])
                ->when($this->status, fn ($q) => $q->where('status', $this->status))
                ->when($this->warehouse, fn ($q) => $q->where(fn ($q) => $q->where('from_warehouse_id', $this->warehouse)->orWhere('to_warehouse_id', $this->warehouse)))
                ->latest('id')
                ->paginate(15),
            'statuses' => TransferStatus::cases(),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'inTransit' => Transfer::where('status', TransferStatus::EnTransito)->count(),
        ]);
    }
}
