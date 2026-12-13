@php use App\Support\Money; use App\Services\CashRegisterService; $diff = (float) $session->difference; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('cash.index')" wire:navigate>Cortes de caja</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $session->folio }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="'Caja '.$session->folio" :subtitle="$session->user->name.' · '.$session->warehouse->label()">
        @if ($session->isOpen())
            <flux:badge color="green">Abierta</flux:badge>
        @else
            <flux:button icon="printer" :href="route('cash.print', ['session' => $session, 'print' => 1])" target="_blank">Imprimir corte</flux:button>
        @endif
    </x-page-header>

    @if ($flashSuccess)
        <x-flash :success="$flashSuccess" />
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Vendido" :value="Money::format($summary['sales_total'])" icon="shopping-bag" tone="blue" :hint="$summary['sales_count'].' tickets · '.$summary['items'].' piezas'" />
        <x-stat-card label="Efectivo esperado" :value="Money::format($session->isOpen() ? $summary['expected_cash'] : $session->expected_cash)" icon="banknotes" tone="zinc" :hint="'Fondo '.Money::format($summary['opening'])" />
        <x-stat-card label="Efectivo contado" :value="$session->isOpen() ? '—' : Money::format($session->counted_cash)" icon="calculator" tone="zinc" :hint="$session->closed_at ? 'Corte '.$session->closed_at->format('d/m/Y H:i').' por '.($session->closer?->name ?? '—') : 'Sin corte'" />
        <x-stat-card label="Diferencia" :value="$session->isOpen() ? '—' : ($diff == 0 ? 'Cuadra' : ($diff < 0 ? '−' : '+').Money::format(abs($diff)))" icon="scale"
            :tone="$session->isOpen() ? 'zinc' : ($diff == 0 ? 'green' : ($diff < 0 ? 'red' : 'amber'))" :hint="$session->isOpen() ? null : ($diff == 0 ? 'Sin diferencias' : ($diff < 0 ? 'Faltante' : 'Sobrante'))" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <flux:heading class="mb-3">Tickets del turno</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Folio</flux:table.column>
                    <flux:table.column>Hora</flux:table.column>
                    <flux:table.column>Cliente</flux:table.column>
                    <flux:table.column>Forma</flux:table.column>
                    <flux:table.column align="end">Total</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($sales as $sale)
                        <flux:table.row :key="$sale->id">
                            <flux:table.cell>
                                @can('ventas.ver')
                                    <flux:link :href="route('sales.show', $sale)" wire:navigate>{{ $sale->folio }}</flux:link>
                                @else
                                    {{ $sale->folio }}
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>{{ $sale->confirmed_at?->format('H:i') }}</flux:table.cell>
                            <flux:table.cell class="max-w-[12rem] truncate">{{ $sale->customer->name }}</flux:table.cell>
                            <flux:table.cell>{{ CashRegisterService::PAYMENT_FORMS[$sale->payment_form] ?? $sale->payment_form }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($sale->total) }}</flux:table.cell>
                            <flux:table.cell align="end"><flux:button size="xs" icon="printer" :href="route('pos.ticket', $sale)" target="_blank" aria-label="Ticket" /></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="6" class="py-8 text-center text-zinc-500">Sin ventas en este turno.</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Por forma de pago</flux:heading>
                <dl class="space-y-1.5">
                    @foreach ($summary['by_form'] as $row)
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ $row['label'] }} · {{ $row['count'] }}</dt><dd class="tabular-nums">{{ Money::format($row['total']) }}</dd></div>
                    @endforeach
                </dl>
            </div>
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Movimientos de efectivo</flux:heading>
                <ul class="space-y-2">
                    @forelse ($session->movements as $m)
                        <li class="flex justify-between gap-2">
                            <span><span @class(['font-medium', 'text-emerald-600' => $m->type === 'entrada', 'text-amber-600' => $m->type === 'retiro'])>{{ $m->type === 'entrada' ? 'Entrada' : 'Retiro' }}</span> · {{ $m->reason }}<span class="block text-xs text-zinc-500">{{ $m->created_at->format('H:i') }}</span></span>
                            <span class="tabular-nums">{{ $m->type === 'retiro' ? '−' : '+' }}{{ Money::format($m->amount) }}</span>
                        </li>
                    @empty
                        <li class="text-zinc-500">Sin entradas ni retiros.</li>
                    @endforelse
                    @foreach ($session->refunds as $nc)
                        <li class="flex justify-between gap-2">
                            <span><span class="font-medium text-red-600">Reembolso</span> · {{ $nc->folio }} ({{ $nc->sale->folio }})</span>
                            <span class="tabular-nums">−{{ Money::format($nc->refunded_total) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if ($session->notes)
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-2">Observaciones</flux:heading>
                    <p class="text-zinc-600 dark:text-zinc-300">{{ $session->notes }}</p>
                </div>
            @endif
        </div>
    </div>
</div>
