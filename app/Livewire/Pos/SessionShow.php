<?php

namespace App\Livewire\Pos;

use App\Models\CashSession;
use App\Services\CashRegisterService;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Detalle de un turno de caja: ventas, movimientos, reembolsos y resultado del corte. */
#[Layout('components.layouts.app')]
class SessionShow extends Component
{
    public CashSession $session;

    public ?string $flashSuccess = null;

    public function mount(CashSession $session): void
    {
        $user = auth()->user();
        abort_unless(
            ($user->can('caja.supervisar') && $user->canUseWarehouse($session->warehouse_id)) || ($user->can('pos.usar') && $session->user_id === $user->id),
            403
        );

        $this->session = $session;
        $this->flashSuccess = session('cash.success');
    }

    public function render(CashRegisterService $register)
    {
        $this->session->load(['user', 'warehouse', 'closer', 'movements.user', 'refunds.sale']);

        return view('livewire.pos.session-show', [
            'summary' => $register->summary($this->session),
            'sales' => $this->session->sales()->with('customer')->latest('id')->get(),
        ])->title('Caja '.$this->session->folio);
    }
}
