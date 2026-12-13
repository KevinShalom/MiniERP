@php use App\Support\Money; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('products.index')" wire:navigate>Productos</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>Kardex</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$product->name" :subtitle="$product->sku.' · '.($product->category?->name ?? 'Sin categoría')">
        @can('inventario.gestionar')
            <flux:button icon="arrows-right-left" :href="route('transfers.create')" wire:navigate>Traspasar</flux:button>
        @endcan
        @can('inventario.gestionar')
            <flux:button icon="arrows-right-left" :href="route('movements.index', ['productId' => $product->id])" wire:navigate>Registrar movimiento</flux:button>
        @endcan
    </x-page-header>

    <div @class(['mb-6 grid gap-4', 'sm:grid-cols-4' => auth()->user()->can('costos.ver'), 'sm:grid-cols-2' => ! auth()->user()->can('costos.ver')])>
        <x-stat-card label="Stock total" :value="$product->stock" :tone="$product->isLowStock() ? 'amber' : 'zinc'" :hint="'Mínimo general: '.$product->min_stock" />
        @can('costos.ver')
        <x-stat-card label="Costo promedio" :value="Money::format($product->cost)" />
        @endcan
        <x-stat-card label="Precio (sin IVA)" :value="Money::format($product->price)" :hint="'Con IVA: '.Money::format($product->priceWithTax())" />
        @can('costos.ver')
        <x-stat-card label="Valor en inventario" :value="Money::format($product->stock * (float) $product->cost)" tone="blue" />
        @endcan
    </div>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <flux:heading class="mb-3">Existencias por almacén</flux:heading>
    <flux:table class="mb-8">
        <flux:table.columns>
            <flux:table.column>Almacén</flux:table.column>
            <flux:table.column>Ubicación</flux:table.column>
            <flux:table.column align="end">Stock</flux:table.column>
            <flux:table.column align="end">Mínimo</flux:table.column>
            <flux:table.column align="end">En camino</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($warehouses as $w)
                @php $st = $stocks->get($w->id); $qty = $st?->stock ?? 0; $min = $st?->min_stock ?? $product->min_stock; @endphp
                <flux:table.row :key="'st-'.$w->id">
                    <flux:table.cell>
                        <span class="font-medium">{{ $w->name }}</span> <flux:badge size="sm">{{ $w->code }}</flux:badge>
                        @unless ($w->is_active)<flux:badge size="sm" color="zinc">Inactivo</flux:badge>@endunless
                    </flux:table.cell>
                    <flux:table.cell class="text-zinc-500">{{ $st?->location ?? '—' }}</flux:table.cell>
                    <flux:table.cell align="end"><flux:badge size="sm" :color="$qty == 0 ? 'red' : ($qty <= $min ? 'amber' : 'zinc')">{{ $qty }}</flux:badge></flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $min }}@if ($st?->min_stock === null)<span class="text-xs text-zinc-400"> (general)</span>@endif</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $inTransit->get($w->id) ? '+'.$inTransit->get($w->id) : '—' }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @can('productos.gestionar')
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editStock({{ $w->id }})">Mínimo y ubicación</flux:button>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <flux:heading>Kardex</flux:heading>
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="warehouse">
                <flux:select.option value="">Todos los almacenes</flux:select.option>
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$movements">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Almacén</flux:table.column>
            <flux:table.column>Tipo</flux:table.column>
            <flux:table.column>Referencia</flux:table.column>
            <flux:table.column align="end">Cantidad</flux:table.column>
            <flux:table.column align="end">Saldo almacén</flux:table.column>
            <flux:table.column align="end">Total</flux:table.column>
            @can('costos.ver')<flux:table.column align="end">Costo unit.</flux:table.column>@endcan
            <flux:table.column>Usuario</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($movements as $m)
                <flux:table.row :key="$m->id">
                    <flux:table.cell>{{ $m->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm">{{ $m->warehouse?->code ?? '—' }}</flux:badge></flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$m->type->color()">{{ $m->type->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">
                        @if ($m->sale && auth()->user()->can('ventas.ver'))
                            <flux:link :href="route('sales.show', $m->sale)" wire:navigate>{{ $m->notes }}</flux:link>
                        @elseif ($m->transfer_id && auth()->user()->can('inventario.ver'))
                            <flux:link :href="route('transfers.show', $m->transfer_id)" wire:navigate>{{ $m->notes }}</flux:link>
                        @elseif ($m->purchase_order_id && auth()->user()->can('compras.ver'))
                            <flux:link :href="route('purchases.show', $m->purchase_order_id)" wire:navigate>{{ $m->notes }}</flux:link>
                        @else
                            {{ $m->notes ?? '—' }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums {{ $m->quantity > 0 ? 'text-emerald-600' : 'text-red-600' }}">
                        {{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ $m->stock_after }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums text-zinc-500">{{ $m->total_after ?? '—' }}</flux:table.cell>
                    @can('costos.ver')<flux:table.cell align="end" class="tabular-nums">{{ $m->unit_cost !== null ? Money::format($m->unit_cost) : '—' }}</flux:table.cell>@endcan
                    <flux:table.cell>{{ $m->user?->name ?? 'Sistema' }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="9" class="py-10 text-center text-zinc-500">Este producto aún no tiene movimientos.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showStockForm" class="w-full max-w-md">
        <form wire:submit="saveStock" class="space-y-5">
            <flux:heading size="lg">Mínimo y ubicación</flux:heading>
            <flux:input wire:model="min_stock" type="number" min="0" label="Stock mínimo en este almacén" :placeholder="'General: '.$product->min_stock" description="Vacío = usa el mínimo general del producto." />
            <flux:input wire:model="location" label="Ubicación" placeholder="Pasillo 3 · Anaquel B" maxlength="40" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
