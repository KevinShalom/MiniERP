<?php

namespace App\Livewire\Pos;

use App\Models\CashSession;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Historial de cortes. El supervisor ve todas las cajas; el cajero, solo las suyas. */
#[Layout('components.layouts.app')]
#[Title('Cortes de caja')]
class Sessions extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cashier = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('caja.supervisar') || auth()->user()->can('pos.usar'), 403);
    }

    public function render()
    {
        $supervisor = auth()->user()->can('caja.supervisar');
        $ids = auth()->user()->allowedWarehouseIds();

        $query = CashSession::query()
            ->with(['user', 'warehouse'])
            ->withCount('sales')
            ->withSum('sales', 'total')
            ->when(! $supervisor, fn ($q) => $q->where('user_id', auth()->id()))
            ->when($supervisor && $ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->when($supervisor && $this->cashier, fn ($q) => $q->where('user_id', $this->cashier));

        $closed = (clone $query)->whereNotNull('closed_at')->where('closed_at', '>=', now()->subDays(30));

        return view('livewire.pos.sessions', [
            'sessions' => $query->latest('opened_at')->paginate(15),
            'supervisor' => $supervisor,
            'cashiers' => $supervisor ? User::whereIn('id', CashSession::select('user_id'))->orderBy('name')->get() : collect(),
            'shortage' => (float) (clone $closed)->where('difference', '<', 0)->sum('difference'),
            'surplus' => (float) (clone $closed)->where('difference', '>', 0)->sum('difference'),
            'closedCount' => (clone $closed)->count(),
            'openCount' => (clone $query)->whereNull('closed_at')->count(),
        ]);
    }
}
