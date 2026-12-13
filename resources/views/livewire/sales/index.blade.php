@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Ventas" subtitle="Cotizaciones en borrador, ventas confirmadas y canceladas">
        @can('ventas.gestionar')
        <flux:button variant="primary" icon="plus" :href="route('sales.create')" wire:navigate>Nueva venta</flux:button>
        @endcan
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <div class="w-full sm:w-64">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Folio, cliente o RFC" clearable />
        </div>
        <div class="w-full sm:w-44">
            <flux:select wire:model.live="status">
                <flux:select.option value="">Todos los estados</flux:select.option>
                @foreach ($statuses as $s)
                    <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:input type="date" wire:model.live="from" aria-label="Desde" class="sm:w-40" />
        <flux:input type="date" wire:model.live="to" aria-label="Hasta" class="sm:w-40" />
        @if ($search || $status || $from || $to)
            <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="clearFilters">Limpiar</flux:button>
        @endif
        <div class="ml-auto text-sm text-zinc-500">Total confirmado con filtros: <span class="font-semibold text-zinc-900 tabular-nums dark:text-white">{{ Money::format($filteredTotal) }}</span></div>
    </div>

    <flux:table :paginate="$sales">
        <flux:table.columns>
            <flux:table.column>Folio</flux:table.column>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Cliente</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column>Cobranza</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($sales as $sale)
                <flux:table.row :key="$sale->id">
                    <flux:table.cell>
                        <flux:link :href="route('sales.show', $sale)" wire:navigate class="font-medium">{{ $sale->displayFolio() }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell>{{ $sale->issued_at->format('d/m/Y') }}</flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">{{ $sale->customer->name }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$sale->status->color()">{{ $sale->status->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>
                        @if ($sale->status === \App\Enums\SaleStatus::Confirmada)
                            <flux:badge size="sm" :color="$sale->isOverdue() ? 'red' : $sale->paymentStatus()->color()">
                                {{ $sale->isOverdue() ? 'Vencida' : $sale->paymentStatus()->label() }}
                            </flux:badge>
                        @else
                            <span class="text-zinc-400">—</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ Money::format($sale->total) }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">No hay ventas con esos filtros.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
