@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Reportes" subtitle="Lo que ves en pantalla es lo que se descarga en Excel">
        <flux:button variant="primary" icon="arrow-down-tray"
            :href="route('reports.export', ['report' => $tab, 'from' => $from, 'to' => $to, 'warehouse' => $warehouse])">Exportar a Excel</flux:button>
    </x-page-header>

    <div class="mb-4 flex flex-wrap gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800">
        @foreach ($tabs as $key => $t)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                @class(['flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition',
                    'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' => $tab === $key,
                    'text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200' => $tab !== $key])>
                <flux:icon :name="$t['icon']" class="size-4" /> {{ $t['label'] }}
            </button>
        @endforeach
    </div>

    @if ($tab !== 'inventario')
        <div class="mb-6 flex flex-wrap items-center gap-2">
            <flux:input type="date" wire:model.live="from" aria-label="Desde" class="sm:w-40" />
            <span class="text-zinc-400">a</span>
            <flux:input type="date" wire:model.live="to" aria-label="Hasta" class="sm:w-40" />
            <flux:button size="sm" variant="ghost" wire:click="setRange('mes')">Este mes</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="setRange('trimestre')">3 meses</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="setRange('seis')">6 meses</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="setRange('anio')">Este año</flux:button>
        </div>
    @else
        <div class="mb-6 flex flex-wrap items-center gap-3">
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="warehouse">
                    <flux:select.option value="">Todos los almacenes</flux:select.option>
                    @foreach ($warehouses as $w)
                        <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:text>Existencias al {{ now()->translatedFormat('j \\d\\e F \\d\\e Y') }}, valorizadas al costo promedio y al precio de venta.</flux:text>
        </div>
    @endif

    <div wire:loading.class="opacity-50" class="transition-opacity">
        @switch($tab)
            @case('ventas')
                @php $sub = $rows->sum('subtotal'); $cost = $rows->sum('cost'); $max = max($rows->max('subtotal') ?? 0, 1); @endphp
                <div @class(['mb-6 grid gap-4', 'sm:grid-cols-4' => $showCosts, 'sm:grid-cols-2' => ! $showCosts])>
                    <x-stat-card label="Ventas netas (con IVA)" :value="Money::format($rows->sum('total'))" :hint="$rows->sum('count').' ventas'.($rows->sum('returns') > 0 ? ' · devoluciones −'.Money::format($rows->sum('returns')) : '')" />
                    <x-stat-card label="Venta sin IVA" :value="Money::format($sub)" />
                    @if ($showCosts)
                        <x-stat-card label="Margen bruto" :value="Money::format($sub - $cost)" tone="green" :hint="'Costo: '.Money::format($cost)" />
                        <x-stat-card label="Margen %" :value="number_format($sub > 0 ? ($sub - $cost) / $sub * 100 : 0, 1).'%'" tone="blue" />
                    @endif
                </div>
                @if ($rows->isNotEmpty())
                    <div class="mb-6 rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 dark:border-zinc-700 dark:bg-zinc-900">
                        <div class="flex items-end gap-3">
                            @foreach ($rows as $r)
                                <div class="flex flex-1 flex-col items-center gap-1">
                                    <div class="flex h-40 w-full items-end justify-center gap-1">
                                        <div class="w-1/2 rounded-t bg-sky-500" style="height: {{ max($r['subtotal'] / $max * 100, 2) }}%" title="Venta {{ Money::format($r['subtotal']) }}"></div>
                                        @if ($showCosts)
                                            <div class="w-1/2 rounded-t bg-emerald-500" style="height: {{ max($r['margin'] / $max * 100, 1) }}%" title="Margen {{ Money::format($r['margin']) }}"></div>
                                        @endif
                                    </div>
                                    <span class="text-xs text-zinc-500">{{ \Illuminate\Support\Str::of($r['label'])->before(' ')->substr(0, 3) }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 flex gap-4 text-xs text-zinc-500">
                            <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-sky-500"></span>Venta neta</span>
                            @if ($showCosts)
                                <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-emerald-500"></span>Margen bruto</span>
                            @endif
                        </div>
                    </div>
                @endif
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Mes</flux:table.column>
                        <flux:table.column align="end">Ventas</flux:table.column>
                        <flux:table.column align="end">Venta neta</flux:table.column>
                        <flux:table.column align="end">Total</flux:table.column>
                        <flux:table.column align="end">Devoluciones</flux:table.column>
                        @if ($showCosts)
                            <flux:table.column align="end">Costo</flux:table.column>
                            <flux:table.column align="end">Margen</flux:table.column>
                            <flux:table.column align="end">Margen %</flux:table.column>
                        @endif
                        <flux:table.column align="end">Ticket prom.</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($rows as $r)
                            <flux:table.row :key="$r['month']">
                                <flux:table.cell class="font-medium">{{ $r['label'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $r['count'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['subtotal']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['total']) }}</flux:table.cell>
                                <flux:table.cell align="end" @class(['tabular-nums', 'text-amber-600' => $r['returns'] > 0, 'text-zinc-400' => $r['returns'] == 0])>{{ $r['returns'] > 0 ? '−'.Money::format($r['returns']) : '—' }}</flux:table.cell>
                                @if ($showCosts)
                                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['cost']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-emerald-600">{{ Money::format($r['margin']) }}</flux:table.cell>
                                    <flux:table.cell align="end">{{ number_format($r['margin_pct'], 1) }}%</flux:table.cell>
                                @endif
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['avg_ticket']) }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">Sin ventas en el periodo.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                @break

            @case('clientes')
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Cliente</flux:table.column>
                        <flux:table.column>RFC</flux:table.column>
                        <flux:table.column align="end">Ventas</flux:table.column>
                        <flux:table.column align="end">Total</flux:table.column>
                        <flux:table.column align="end">Pagado</flux:table.column>
                        <flux:table.column align="end">Saldo</flux:table.column>
                        <flux:table.column>Participación</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @php $grand = max($rows->sum('total'), 1); @endphp
                        @forelse ($rows as $r)
                            <flux:table.row :key="$r['rfc'].$r['name']">
                                <flux:table.cell class="max-w-xs truncate font-medium">{{ $r['name'] }}</flux:table.cell>
                                <flux:table.cell class="font-mono text-xs">{{ $r['rfc'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $r['count'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['total']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['paid']) }}</flux:table.cell>
                                <flux:table.cell align="end" @class(['tabular-nums', 'text-red-600' => $r['balance'] > 0])>{{ Money::format($r['balance']) }}</flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-24 rounded-full bg-zinc-100 dark:bg-zinc-700"><div class="h-1.5 rounded-full bg-sky-500" style="width: {{ $r['total'] / $grand * 100 }}%"></div></div>
                                        <span class="text-xs text-zinc-500">{{ number_format($r['total'] / $grand * 100, 1) }}%</span>
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">Sin ventas en el periodo.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                @break

            @case('productos')
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>SKU</flux:table.column>
                        <flux:table.column>Producto</flux:table.column>
                        <flux:table.column>Categoría</flux:table.column>
                        <flux:table.column align="end">Piezas</flux:table.column>
                        <flux:table.column align="end">Venta</flux:table.column>
                        @if ($showCosts)
                            <flux:table.column align="end">Costo</flux:table.column>
                            <flux:table.column align="end">Margen</flux:table.column>
                            <flux:table.column align="end">Margen %</flux:table.column>
                        @endif
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($rows as $r)
                            <flux:table.row :key="$r['sku']">
                                <flux:table.cell class="font-mono text-xs">{{ $r['sku'] }}</flux:table.cell>
                                <flux:table.cell class="font-medium">{{ $r['name'] }}</flux:table.cell>
                                <flux:table.cell>{{ $r['category'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $r['qty'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['revenue']) }}</flux:table.cell>
                                @if ($showCosts)
                                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['cost']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-emerald-600">{{ Money::format($r['margin']) }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <flux:badge size="sm" :color="$r['margin_pct'] >= 35 ? 'green' : ($r['margin_pct'] >= 25 ? 'amber' : 'red')">{{ number_format($r['margin_pct'], 1) }}%</flux:badge>
                                    </flux:table.cell>
                                @endif
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">Sin ventas en el periodo.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                @break

            @case('inventario')
                <div class="mb-6 grid gap-4 sm:grid-cols-4">
                    <x-stat-card label="Productos activos" :value="$rows->count()" />
                    <x-stat-card label="Piezas en almacén" :value="number_format($rows->sum('stock'))" />
                    <x-stat-card label="Valor a costo" :value="Money::format($rows->sum('value'))" tone="blue" />
                    <x-stat-card label="Valor a precio de venta" :value="Money::format($rows->sum('retail_value'))" tone="green" :hint="'Utilidad potencial: '.Money::format($rows->sum('retail_value') - $rows->sum('value'))" />
                </div>
                @if ($byWarehouse->isNotEmpty())
                    @php $maxValue = max($byWarehouse->max('value'), 1); @endphp
                    <div class="mb-6 rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                        <flux:heading class="mb-4">Valor por almacén</flux:heading>
                        <div class="space-y-3">
                            @foreach ($byWarehouse as $w)
                                <div class="text-sm">
                                    <div class="flex justify-between gap-2"><span><flux:badge size="sm">{{ $w['code'] }}</flux:badge> {{ $w['name'] }}</span><span class="tabular-nums text-zinc-500">{{ number_format($w['pieces']) }} pzas · {{ Money::format($w['value']) }}</span></div>
                                    <div class="mt-1 h-2 rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-2 rounded-full bg-sky-500" style="width: {{ $w['value'] / $maxValue * 100 }}%"></div></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>SKU</flux:table.column>
                        <flux:table.column>Producto</flux:table.column>
                        <flux:table.column>Categoría</flux:table.column>
                        @if ($warehouse)<flux:table.column>Ubicación</flux:table.column>@endif
                        <flux:table.column align="end">Stock</flux:table.column>
                        <flux:table.column align="end">Costo prom.</flux:table.column>
                        <flux:table.column align="end">Valor a costo</flux:table.column>
                        <flux:table.column align="end">Valor a precio</flux:table.column>
                        <flux:table.column>Estado</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($rows as $r)
                            <flux:table.row :key="$r['sku']">
                                <flux:table.cell class="font-mono text-xs">{{ $r['sku'] }}</flux:table.cell>
                                <flux:table.cell class="font-medium">{{ $r['name'] }}</flux:table.cell>
                                <flux:table.cell>{{ $r['category'] }}</flux:table.cell>
                                @if ($warehouse)<flux:table.cell class="text-zinc-500">{{ $r['location'] ?? '—' }}</flux:table.cell>@endif
                                <flux:table.cell align="end">{{ $r['stock'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['cost']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['value']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['retail_value']) }}</flux:table.cell>
                                <flux:table.cell><flux:badge size="sm" :color="$r['status'] === 'OK' ? 'green' : ($r['status'] === 'Agotado' ? 'red' : 'amber')">{{ $r['status'] }}</flux:badge></flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
                @break

            @case('compras')
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Proveedor</flux:table.column>
                        <flux:table.column align="end">Órdenes</flux:table.column>
                        <flux:table.column align="end">Abiertas</flux:table.column>
                        <flux:table.column align="end">Total comprado</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($rows as $r)
                            <flux:table.row :key="$r['name']">
                                <flux:table.cell class="font-medium">{{ $r['name'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $r['count'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $r['open'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Money::format($r['total']) }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="4" class="py-10 text-center text-zinc-500">Sin compras en el periodo.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                @break

            @case('flujo')
                <div class="mb-6 grid gap-4 sm:grid-cols-3">
                    <x-stat-card label="Entradas" :value="Money::format($rows->sum('income'))" icon="arrow-down-left" tone="green" />
                    <x-stat-card label="Salidas" :value="Money::format($rows->sum('expense'))" icon="arrow-up-right" tone="red" />
                    <x-stat-card label="Flujo neto" :value="Money::format($rows->sum('net'))" icon="scale" :tone="$rows->sum('net') >= 0 ? 'blue' : 'red'" hint="Sin transferencias entre cuentas propias" />
                </div>
                <div class="grid gap-6 lg:grid-cols-2">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Mes</flux:table.column>
                            <flux:table.column align="end">Entradas</flux:table.column>
                            <flux:table.column align="end">Salidas</flux:table.column>
                            <flux:table.column align="end">Neto</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($rows as $r)
                                <flux:table.row :key="$r['month']">
                                    <flux:table.cell class="font-medium">{{ $r['label'] }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-emerald-600">{{ Money::format($r['income']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-rose-600">{{ Money::format($r['expense']) }}</flux:table.cell>
                                    <flux:table.cell align="end" @class(['tabular-nums font-medium', 'text-rose-600' => $r['net'] < 0])>{{ Money::format($r['net']) }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Categoría</flux:table.column>
                            <flux:table.column align="end">Movimientos</flux:table.column>
                            <flux:table.column align="end">Importe</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($byCategory as $c)
                                <flux:table.row :key="$c['category'].$c['type']">
                                    <flux:table.cell><flux:badge size="sm" :color="$c['type'] === 'ingreso' ? 'emerald' : 'rose'">{{ $c['label'] }}</flux:badge></flux:table.cell>
                                    <flux:table.cell align="end">{{ $c['count'] }}</flux:table.cell>
                                    <flux:table.cell align="end" @class(['tabular-nums', 'text-emerald-600' => $c['type'] === 'ingreso', 'text-rose-600' => $c['type'] === 'egreso'])>{{ $c['type'] === 'egreso' ? '−' : '' }}{{ Money::format($c['total']) }}</flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row><flux:table.cell colspan="3" class="py-10 text-center text-zinc-500">Sin movimientos en el periodo.</flux:table.cell></flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
                @break
        @endswitch
    </div>
</div>
