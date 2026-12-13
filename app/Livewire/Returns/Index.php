<?php

namespace App\Livewire\Returns;

use App\Models\CreditNote;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Notas de crédito emitidas por devoluciones. */
#[Layout('components.layouts.app')]
#[Title('Devoluciones')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('ventas.ver');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'reason'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $ids = auth()->user()->allowedWarehouseIds();
        $base = CreditNote::query()->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids));
        $month = (clone $base)->where('issued_at', '>=', now()->startOfMonth());

        return view('livewire.returns.index', [
            'notes' => (clone $base)->with(['sale', 'customer', 'user', 'items'])
                ->when($this->reason, fn ($q) => $q->where('reason', $this->reason))
                ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                    ->where('folio', 'like', "%{$this->search}%")
                    ->orWhereHas('sale', fn ($s) => $s->where('folio', 'like', "%{$this->search}%"))
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$this->search}%"))))
                ->latest('issued_at')->latest('id')
                ->paginate(15),
            'monthTotal' => (float) (clone $month)->sum('total'),
            'monthRefunded' => (float) (clone $month)->sum('refunded_total'),
            'monthCount' => (clone $month)->count(),
        ]);
    }
}
