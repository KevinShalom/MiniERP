@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Dashboard" :subtitle="'Resumen al '.now()->translatedFormat('j \\d\\e F \\d\\e Y')">
        @can('ventas.gestionar')
            <flux:button variant="primary" icon="plus" :href="route('sales.create')" wire:navigate>Nueva venta</flux:button>
        @endcan
    </x-page-header>

    @if (auth()->user()->roles->reject->isEveryone()->isEmpty())
        <flux:callout icon="user-circle" color="sky" class="mb-6" heading="Aún no tienes roles asignados"
            text="Pídele a un administrador que te asigne uno en Usuarios. Mientras tanto solo tienes lo que da el rol @todos." />
    @endif

    @php
        $cols = match (count($cards)) { 1 => 'sm:max-w-sm', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-2 xl:grid-cols-3', 4 => 'sm:grid-cols-2 xl:grid-cols-4', 5 => 'sm:grid-cols-2 xl:grid-cols-5', 6 => 'sm:grid-cols-2 xl:grid-cols-3', default => 'sm:grid-cols-2 xl:grid-cols-4' };
    @endphp
    <div class="grid gap-4 {{ $cols }}">
        @foreach ($cards as $card)
            @if (! empty($card['href']))
                <a href="{{ $card['href'] }}" wire:navigate class="block transition hover:-translate-y-0.5">
                    <x-stat-card :label="$card['label']" :value="$card['value']" :icon="$card['icon']" :tone="$card['tone']" :hint="$card['hint'] ?? null" />
                </a>
            @else
                <x-stat-card :label="$card['label']" :value="$card['value']" :icon="$card['icon']" :tone="$card['tone']" :hint="$card['hint'] ?? null" />
            @endif
        @endforeach
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        @can('ventas.ver')
        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 lg:col-span-2 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>Ventas de los últimos 6 meses</flux:heading>
            <div class="mt-6 flex items-end gap-3">
                @foreach ($chart as $bar)
                    <div class="flex flex-1 flex-col items-center gap-2">
                        <div class="flex h-48 w-full flex-col items-center justify-end gap-1">
                            <span class="text-xs tabular-nums text-zinc-500">{{ $bar['total'] > 0 ? '$'.number_format($bar['total'] / 1000, 1).'k' : '' }}</span>
                            <div class="w-full rounded-t-md bg-sky-500 transition-all dark:bg-sky-400"
                                 style="height: {{ max(($bar['total'] / $chartMax) * 85, 1) }}%"
                                 title="{{ Money::format($bar['total']) }}"></div>
                        </div>
                        <span class="text-xs text-zinc-500">{{ $bar['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        @endcan

        <div @class(['rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 dark:border-zinc-700 dark:bg-zinc-900', 'lg:col-span-3' => ! auth()->user()->can('ventas.ver')])>
            <div class="flex items-center justify-between">
                <flux:heading>Stock bajo</flux:heading>
                <div class="flex items-center gap-3">
                    @can('inventario.gestionar')
                        @if ($lowStockCount)
                            <flux:button size="xs" icon="arrows-right-left" :href="route('transfers.create')" wire:navigate>Traspasar</flux:button>
                        @endif
                    @endcan
                    <flux:link :href="route('products.index', ['lowStock' => 1])" wire:navigate class="text-sm">Ver todos</flux:link>
                </div>
            </div>
            <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($lowStock as $st)
                    <li class="flex items-center justify-between py-2 text-sm">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $st->product->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $st->product->sku }} · <span class="font-medium">{{ $st->warehouse->code }}</span> · mín. {{ $st->effectiveMin() }}</div>
                        </div>
                        <flux:badge size="sm" :color="$st->stock == 0 ? 'red' : 'amber'">{{ $st->stock }}</flux:badge>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-zinc-500">Todo el inventario está en niveles sanos.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>Productos más vendidos (90 días)</flux:heading>
            <ul class="mt-4 space-y-3">
                @php $topMax = max((float) $topProducts->max('amount'), 1); @endphp
                @forelse ($topProducts as $row)
                    <li class="text-sm">
                        <div class="flex justify-between gap-2">
                            <span class="truncate">{{ $row->description }}</span>
                            <span class="tabular-nums text-zinc-500">{{ $row->qty }} pzas · {{ Money::format($row->amount) }}</span>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800">
                            <div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ ($row->amount / $topMax) * 100 }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-zinc-500">Aún no hay ventas confirmadas.</li>
                @endforelse
            </ul>
        </div>

        @can('ventas.ver')
        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>Últimas ventas</flux:heading>
            <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($recentSales as $sale)
                    <li class="flex items-center justify-between py-2 text-sm">
                        <div class="min-w-0">
                            @can('ventas.ver')
                                <flux:link :href="route('sales.show', $sale)" wire:navigate class="font-medium">{{ $sale->displayFolio() }}</flux:link>
                            @else
                                <span class="font-medium">{{ $sale->displayFolio() }}</span>
                            @endcan
                            <div class="truncate text-xs text-zinc-500">{{ $sale->customer->name }}</div>
                        </div>
                        <div class="text-right">
                            <div class="tabular-nums">{{ Money::format($sale->total) }}</div>
                            <flux:badge size="sm" :color="$sale->status->color()">{{ $sale->status->label() }}</flux:badge>
                        </div>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-zinc-500">Sin ventas registradas.</li>
                @endforelse
            </ul>
        </div>
        @endcan
    </div>
</div>
