@php use App\Support\Money; use App\Livewire\Payables\Index as Payables; @endphp

<div>
    <x-page-header title="Cuentas por pagar" :subtitle="'Debes a proveedores '.Money::format($grandTotal).' · pagado este mes '.Money::format($paidThisMonth)">
        <flux:button icon="truck" :href="route('purchases.index')" wire:navigate>Órdenes de compra</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($summary as $key => $row)
            <button type="button" wire:click="$set('bucket', '{{ $bucket === $key ? '' : $key }}')" class="text-left">
                <x-stat-card :label="$row['label']" :value="Money::format($row['total'])"
                    :hint="$row['count'].' '.($row['count'] === 1 ? 'orden' : 'órdenes')"
                    :tone="match ($key) { 'corriente' => 'green', 'semana' => 'blue', '1-30' => 'amber', default => 'red' }"
                    :icon="match ($key) { 'corriente' => 'check-circle', 'semana' => 'calendar', '1-30' => 'clock', default => 'exclamation-triangle' }"
                    @class(['ring-2 ring-sky-500' => $bucket === $key, 'transition hover:border-zinc-400']) />
            </button>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <div class="w-full sm:w-72">
                    <flux:select wire:model.live="supplier" size="sm">
                        <flux:select.option value="">Todos los proveedores</flux:select.option>
                        @foreach ($suppliers as $s)
                            <flux:select.option :value="$s->id">{{ $s->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                @if ($bucket)
                    <flux:badge size="sm">{{ Payables::BUCKETS[$bucket] }}</flux:badge>
                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="$set('bucket', '')">Quitar filtro</flux:button>
                @endif
            </div>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Orden</flux:table.column>
                    <flux:table.column>Proveedor</flux:table.column>
                    <flux:table.column>Vence</flux:table.column>
                    <flux:table.column align="end">Saldo</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($orders as $order)
                        <flux:table.row :key="$order->id">
                            <flux:table.cell>
                                <flux:link :href="route('purchases.show', $order)" wire:navigate class="font-medium">{{ $order->folio }}</flux:link>
                                @if ($order->supplier_invoice)
                                    <div class="text-xs text-zinc-500">Fact. {{ $order->supplier_invoice }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="max-w-[14rem] truncate">{{ $order->supplier->name }}</flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $order->due_date?->format('d/m/Y') ?? '—' }}</div>
                                @if ($order->days_overdue > 0)
                                    <flux:badge size="sm" :color="$order->days_overdue > 30 ? 'red' : 'amber'">{{ $order->days_overdue }} {{ $order->days_overdue === 1 ? 'día' : 'días' }} vencida</flux:badge>
                                @elseif ($order->bucket === 'semana')
                                    <flux:badge size="sm" color="sky">{{ $order->due_date->isToday() ? 'Vence hoy' : 'En '.(int) today()->diffInDays($order->due_date).' días' }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <div class="tabular-nums font-semibold">{{ Money::format($order->payableBalance()) }}</div>
                                @if ((float) $order->paid_total > 0)
                                    <div class="text-xs tabular-nums text-zinc-500">de {{ Money::format($order->payable_total) }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                @can('pagos.gestionar')
                                    <flux:button size="xs" variant="primary" icon="banknotes" wire:click="openSupplierPayment({{ $order->id }})">Pagar</flux:button>
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="py-10 text-center text-zinc-500">No hay saldos pendientes con proveedores.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading>Saldo por proveedor</flux:heading>
                @php $max = max($bySupplier->max('total') ?? 0, 1); @endphp
                <ul class="mt-4 space-y-3">
                    @forelse ($bySupplier as $row)
                        <li class="text-sm">
                            <button type="button" class="w-full text-left" wire:click="$set('supplier', '{{ $supplier == $row['supplier']->id ? '' : $row['supplier']->id }}')">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate">{{ $row['supplier']->name }}</span>
                                    <span class="tabular-nums font-medium">{{ Money::format($row['total']) }}</span>
                                </div>
                                <div class="mt-1 flex h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                    <div class="h-1.5 bg-red-500" style="width: {{ $row['overdue'] / $max * 100 }}%"></div>
                                    <div class="h-1.5 bg-sky-500" style="width: {{ ($row['total'] - $row['overdue']) / $max * 100 }}%"></div>
                                </div>
                            </button>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-zinc-500">No le debes a nadie.</li>
                    @endforelse
                </ul>
                <div class="mt-4 flex gap-4 text-xs text-zinc-500">
                    <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-red-500"></span>Vencido</span>
                    <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-sky-500"></span>Por vencer</span>
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading>Últimos pagos</flux:heading>
                <ul class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse ($recentPayments as $p)
                        <li class="flex items-center justify-between gap-2 py-2 text-sm">
                            <div class="min-w-0">
                                <div class="truncate">{{ $p->supplier->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $p->paid_at->format('d/m/Y') }} · {{ $p->purchaseOrder->folio }}</div>
                            </div>
                            <span class="tabular-nums text-emerald-600">{{ Money::format($p->amount) }}</span>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-zinc-500">Sin pagos registrados.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    @can('pagos.gestionar')
        @include('livewire.partials.supplier-payment-modal')
    @endcan
</div>
