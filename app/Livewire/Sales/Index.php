<?php

namespace App\Livewire\Sales;

use App\Enums\SaleStatus;
use App\Models\Sale;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Ventas')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('ventas.ver');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'from', 'to']);
    }

    public function render()
    {
        $query = Sale::query()
            ->when(($ids = auth()->user()->allowedWarehouseIds()) !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->with('customer')
            ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                ->where('folio', 'like', "%{$this->search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$this->search}%")->orWhere('rfc', 'like', "%{$this->search}%"))))
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->from, fn ($q) => $q->whereDate('issued_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('issued_at', '<=', $this->to));

        return view('livewire.sales.index', [
            'sales' => (clone $query)->latest('issued_at')->latest('id')->paginate(15),
            'filteredTotal' => (float) (clone $query)->where('status', SaleStatus::Confirmada)->sum('total'),
            'statuses' => SaleStatus::cases(),
        ]);
    }
}
