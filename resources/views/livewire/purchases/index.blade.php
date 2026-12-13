@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Compras" subtitle="Órdenes de compra a proveedores y su recepción en almacén">
        <flux:button :href="route('suppliers.index')" icon="building-storefront" wire:navigate>Proveedores</flux:button>
        @can('compras.gestionar')
        <flux:button variant="primary" icon="plus" :href="route('purchases.create')" wire:navigate>Nueva orden</flux:button>
        @endcan
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Órdenes por recibir" :value="$openCount" icon="truck" tone="blue" />
        <x-stat-card label="Monto por recibir" :value="Money::format($openTotal)" icon="banknotes" />
        <x-stat-card label="Atrasadas" :value="$lateCount" icon="clock" :tone="$lateCount ? 'red' : 'zinc'" hint="Pasaron su fecha esperada" />
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Folio o proveedor" clearable />
        </div>
        <div class="w-full sm:w-52">
            <flux:select wire:model.live="status">
                <flux:select.option value="">Todos los estados</flux:select.option>
                @foreach ($statuses as $s)
                    <flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$orders">
        <flux:table.columns>
            <flux:table.column>Folio</flux:table.column>
            <flux:table.column>Proveedor</flux:table.column>
            <flux:table.column>Ordenada</flux:table.column>
            <flux:table.column>Esperada</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column>Recibido</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($orders as $order)
                <flux:table.row :key="$order->id">
                    <flux:table.cell><flux:link :href="route('purchases.show', $order)" wire:navigate class="font-medium">{{ $order->displayFolio() }}</flux:link></flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">{{ $order->supplier->name }}</flux:table.cell>
                    <flux:table.cell>{{ $order->ordered_at?->format('d/m/Y') ?? '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <span @class(['font-medium text-red-600' => $order->isLate()])>{{ $order->expected_at?->format('d/m/Y') ?? '—' }}</span>
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$order->status->color()">{{ $order->status->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-2">
                            <div class="h-1.5 w-20 rounded-full bg-zinc-100 dark:bg-zinc-700">
                                <div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ $order->receivedPercent() }}%"></div>
                            </div>
                            <span class="text-xs tabular-nums text-zinc-500">{{ $order->receivedPercent() }}%</span>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ Money::format($order->total) }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">No hay órdenes de compra.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
