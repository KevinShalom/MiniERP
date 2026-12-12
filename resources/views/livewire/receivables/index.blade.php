@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Cuentas por cobrar" :subtitle="'Saldo total: '.Money::format($grandTotal).' · antigüedad de saldos'" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($summary as $key => $row)
            <button type="button" wire:click="$set('bucket', '{{ $bucket === $key ? '' : $key }}')" class="text-left">
                <x-stat-card :label="$row['label']" :value="Money::format($row['total'])"
                    :hint="$row['count'].' '.($row['count'] === 1 ? 'venta' : 'ventas')"
                    :tone="$key === 'corriente' ? 'green' : ($key === '1-30' ? 'amber' : 'red')"
                    @class(['ring-2 ring-sky-500' => $bucket === $key, 'transition hover:border-zinc-400']) />
            </button>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($bucket)
                <div class="mb-3 flex items-center gap-2 text-sm">
                    Filtrando: <flux:badge size="sm">{{ \App\Livewire\Receivables\Index::BUCKETS[$bucket] }}</flux:badge>
                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="$set('bucket', '')">Quitar</flux:button>
                </div>
            @endif
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Folio</flux:table.column>
                    <flux:table.column>Cliente</flux:table.column>
                    <flux:table.column>Vence</flux:table.column>
                    <flux:table.column align="end">Días vencida</flux:table.column>
                    <flux:table.column align="end">Total</flux:table.column>
                    <flux:table.column align="end">Saldo</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($sales as $sale)
                        <flux:table.row :key="$sale->id">
                            <flux:table.cell><flux:link :href="route('sales.show', $sale)" wire:navigate>{{ $sale->folio }}</flux:link></flux:table.cell>
                            <flux:table.cell class="max-w-[14rem] truncate">{{ $sale->customer->name }}</flux:table.cell>
                            <flux:table.cell>{{ $sale->due_date->format('d/m/Y') }}</flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($sale->days_overdue > 0)
                                    <flux:badge size="sm" :color="$sale->days_overdue > 30 ? 'red' : 'amber'">{{ $sale->days_overdue }}</flux:badge>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($sale->total) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums font-medium">{{ Money::format($sale->balance()) }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">Sin saldos pendientes. 🎉</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>Clientes con mayor saldo</flux:heading>
            <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($byCustomer as $row)
                    <li class="flex justify-between gap-2 py-2 text-sm">
                        <span class="truncate">{{ $row['customer']->name }}</span>
                        <span class="tabular-nums font-medium">{{ Money::format($row['total']) }}</span>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-zinc-500">Nadie debe nada.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
