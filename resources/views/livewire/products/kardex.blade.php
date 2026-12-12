@php use App\Support\Money; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('products.index')" wire:navigate>Productos</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>Kardex</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$product->name" :subtitle="$product->sku.' · '.($product->category?->name ?? 'Sin categoría')">
        @can('inventario.gestionar')
            <flux:button icon="arrows-right-left" :href="route('movements.index', ['productId' => $product->id])" wire:navigate>Registrar movimiento</flux:button>
        @endcan
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat-card label="Stock actual" :value="$product->stock" :tone="$product->isLowStock() ? 'amber' : 'zinc'" :hint="'Mínimo: '.$product->min_stock" />
        <x-stat-card label="Costo promedio" :value="Money::format($product->cost)" />
        <x-stat-card label="Precio (sin IVA)" :value="Money::format($product->price)" :hint="'Con IVA: '.Money::format($product->priceWithTax())" />
        <x-stat-card label="Valor en inventario" :value="Money::format($product->stock * (float) $product->cost)" tone="blue" />
    </div>

    <flux:table :paginate="$movements">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Tipo</flux:table.column>
            <flux:table.column>Referencia</flux:table.column>
            <flux:table.column align="end">Cantidad</flux:table.column>
            <flux:table.column align="end">Saldo</flux:table.column>
            <flux:table.column align="end">Costo unit.</flux:table.column>
            <flux:table.column>Usuario</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($movements as $m)
                <flux:table.row :key="$m->id">
                    <flux:table.cell>{{ $m->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$m->type->color()">{{ $m->type->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">
                        @if ($m->sale && auth()->user()->can('ventas.gestionar'))
                            <flux:link :href="route('sales.show', $m->sale)" wire:navigate>{{ $m->notes }}</flux:link>
                        @elseif ($m->purchase_order_id && auth()->user()->can('compras.gestionar'))
                            <flux:link :href="route('purchases.show', $m->purchase_order_id)" wire:navigate>{{ $m->notes }}</flux:link>
                        @else
                            {{ $m->notes ?? '—' }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums {{ $m->quantity > 0 ? 'text-emerald-600' : 'text-red-600' }}">
                        {{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ $m->stock_after }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $m->unit_cost !== null ? Money::format($m->unit_cost) : '—' }}</flux:table.cell>
                    <flux:table.cell>{{ $m->user?->name ?? 'Sistema' }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">Este producto aún no tiene movimientos.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
