@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Almacenes" subtitle="Dónde está tu mercancía: bodegas, sucursales y mostradores">
        <flux:button icon="arrows-right-left" :href="route('transfers.index')" wire:navigate>Traspasos</flux:button>
        @can('inventario.gestionar')
        <flux:button variant="primary" icon="plus" wire:click="create">Nuevo almacén</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    @php $totalValue = max((float) $summary->sum('value'), 1); @endphp
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($warehouses as $w)
            @php $s = $summary->get($w->id); @endphp
            <div @class(['relative overflow-hidden rounded-xl border bg-white p-5 shadow-xs dark:bg-zinc-900', 'border-zinc-200/80 dark:border-zinc-700' => $w->is_active, 'border-dashed border-zinc-300 opacity-70 dark:border-zinc-600' => ! $w->is_active]) wire:key="wh-{{ $w->id }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-lg bg-sky-50 font-mono text-xs font-semibold text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">{{ $w->code }}</span>
                        <div>
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $w->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $w->address ?? 'Sin dirección' }}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        @if ($w->is_default)<flux:badge size="sm" color="sky">Predeterminado</flux:badge>@endif
                        @unless ($w->is_active)<flux:badge size="sm">Inactivo</flux:badge>@endunless
                        @can('inventario.gestionar')
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $w->id }})" />
                        @endcan
                    </div>
                </div>

                <dl class="mt-5 grid grid-cols-3 gap-3 text-sm">
                    <div><dt class="text-xs text-zinc-500">Valor a costo</dt><dd class="font-semibold tabular-nums">{{ Money::format($s->value ?? 0) }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Piezas</dt><dd class="font-semibold tabular-nums">{{ number_format($s->pieces ?? 0) }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Productos con stock</dt><dd class="font-semibold tabular-nums">{{ $s->skus ?? 0 }}</dd></div>
                </dl>

                <div class="mt-4 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800">
                    <div class="h-1.5 rounded-full bg-sky-500" style="width: {{ (($s->value ?? 0) / $totalValue) * 100 }}%"></div>
                </div>
                <div class="mt-1 text-xs text-zinc-500">{{ number_format((($s->value ?? 0) / $totalValue) * 100, 1) }}% del valor del inventario</div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <flux:button size="xs" icon="cube" :href="route('products.index', ['warehouse' => $w->id])" wire:navigate>Ver existencias</flux:button>
                    @if ($low->get($w->id))
                        <flux:button size="xs" icon="exclamation-triangle" :href="route('products.index', ['warehouse' => $w->id, 'lowStock' => 1])" wire:navigate>{{ $low->get($w->id) }} en stock bajo</flux:button>
                    @endif
                    @if ($incoming->get($w->id))
                        <flux:badge size="sm" color="amber" icon="truck">{{ $incoming->get($w->id) }} traspaso(s) en camino</flux:badge>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    @can('inventario.gestionar')
    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar almacén' : 'Nuevo almacén' }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="code" label="Clave" placeholder="SUC2" maxlength="10" class="uppercase" />
                <div class="sm:col-span-2"><flux:input wire:model="name" label="Nombre" placeholder="Sucursal Tonalá" /></div>
                <div class="sm:col-span-3"><flux:input wire:model="address" label="Dirección" /></div>
            </div>
            <flux:switch wire:model="is_default" label="Almacén predeterminado" description="Se propone en ventas, compras y movimientos." />
            <flux:switch wire:model="is_active" label="Activo" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
