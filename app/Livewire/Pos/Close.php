<?php

namespace App\Livewire\Pos;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\CashSession;
use App\Services\CashRegisterService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Corte de caja: conteo de billetes y monedas contra el efectivo esperado. */
#[Layout('components.layouts.app')]
#[Title('Corte de caja')]
class Close extends Component
{
    use HasFlashMessages;

    /** @var array<int|string, int|string|null> denominación => piezas */
    public array $count = [];

    public ?string $notes = null;

    public function mount(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');

        if (! $register->currentFor(auth()->user())) {
            $this->redirectRoute('pos.index', navigate: true);

            return;
        }

        $this->count = array_fill_keys(CashSession::DENOMINATIONS, null);
    }

    public function counted(): float
    {
        $total = 0.0;
        foreach ($this->count as $value => $pieces) {
            $total += (int) $pieces * (float) $value;
        }

        return round($total, 2);
    }

    public function close(CashRegisterService $register): void
    {
        $this->authorize('pos.usar');
        $this->validate(['count.*' => ['nullable', 'integer', 'min:0', 'max:100000'], 'notes' => ['nullable', 'string', 'max:500']], attributes: ['count.*' => 'piezas']);

        $session = $register->currentFor(auth()->user());
        $closed = null;

        $ok = $session && $this->attempt(function () use ($register, $session, &$closed) {
            $closed = $register->close($session, $this->counted(), $this->count, $this->notes, auth()->user());
        });

        if ($ok && $closed) {
            session()->flash('cash.success', 'Corte realizado. La caja quedó cerrada.');
            $this->redirectRoute('cash.show', $closed, navigate: true);
        }
    }

    public function render(CashRegisterService $register)
    {
        $session = $register->currentFor(auth()->user());
        $summary = $session ? $register->summary($session) : null;
        $counted = $this->counted();

        return view('livewire.pos.close', [
            'session' => $session,
            'summary' => $summary,
            'counted' => $counted,
            'difference' => $summary ? round($counted - $summary['expected_cash'], 2) : 0,
        ]);
    }
}
