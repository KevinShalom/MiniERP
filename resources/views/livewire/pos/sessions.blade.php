@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Cortes de caja" :subtitle="$supervisor ? 'Todas las cajas del punto de venta' : 'Tus turnos de caja'">
        @can('pos.usar')
            <flux:button variant="primary" icon="calculator" :href="route('pos.index')" wire:navigate>Ir a caja</flux:button>
        @endcan
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Cajas abiertas ahora" :value="(string) $openCount" icon="lock-open" tone="green" />
        <x-stat-card label="Cortes (30 días)" :value="(string) $closedCount" icon="calculator" tone="blue" />
        <x-stat-card label="Faltantes (30 días)" :value="Money::format(abs($shortage))" icon="arrow-trending-down" tone="red" />
        <x-stat-card label="Sobrantes (30 días)" :value="Money::format($surplus)" icon="arrow-trending-up" tone="amber" />
    </div>

    @if ($supervisor && $cashiers->isNotEmpty())
        <div class="mb-4 w-full sm:w-64">
            <flux:select wire:model.live="cashier">
                <flux:select.option value="">Todos los cajeros</flux:select.option>
                @foreach ($cashiers as $c)
                    <flux:select.option :value="$c->id">{{ $c->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    @endif

    <flux:table :paginate="$sessions">
        <flux:table.columns>
            <flux:table.column>Caja</flux:table.column>
            <flux:table.column>Cajero</flux:table.column>
            <flux:table.column>Turno</flux:table.column>
            <flux:table.column align="end">Tickets</flux:table.column>
            <flux:table.column align="end">Vendido</flux:table.column>
            <flux:table.column align="end">Esperado</flux:table.column>
            <flux:table.column align="end">Contado</flux:table.column>
            <flux:table.column align="end">Diferencia</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($sessions as $s)
                @php $diff = (float) $s->difference; @endphp
                <flux:table.row :key="$s->id">
                    <flux:table.cell>
                        <flux:link :href="route('cash.show', $s)" wire:navigate class="font-medium">{{ $s->folio }}</flux:link>
                        <div class="text-xs text-zinc-500">{{ $s->warehouse->code }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $s->user->name }}</flux:table.cell>
                    <flux:table.cell class="text-sm">
                        <div>{{ $s->opened_at->format('d/m/Y H:i') }}</div>
                        <div class="text-xs text-zinc-500">{{ $s->closed_at ? 'a '.$s->closed_at->format('H:i') : '' }}</div>
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ $s->sales_count }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format((float) $s->sales_sum_total) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums text-zinc-500">{{ $s->closed_at ? Money::format($s->expected_cash) : '—' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $s->closed_at ? Money::format($s->counted_cash) : '—' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($s->isOpen())
                            <flux:badge size="sm" color="green">Abierta</flux:badge>
                        @elseif ($diff == 0)
                            <flux:badge size="sm" color="emerald" icon="check">Cuadra</flux:badge>
                        @else
                            <flux:badge size="sm" :color="$diff < 0 ? 'red' : 'amber'">{{ $diff < 0 ? '−' : '+' }}{{ Money::format(abs($diff)) }}</flux:badge>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">Aún no hay turnos de caja.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
