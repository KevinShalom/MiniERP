@php use App\Support\Money; use App\Enums\MovementType; @endphp

<div>
    <x-page-header title="Movimientos de inventario" subtitle="Entradas, salidas y ajustes por conteo físico en cada almacén (kardex general)">
        @can('inventario.gestionar')
        <flux:button variant="primary" icon="plus" wire:click="create">Registrar movimiento</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Producto o SKU" clearable />
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="warehouse">
                <flux:select.option value="">Todos los almacenes</flux:select.option>
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="type">
                <flux:select.option value="">Todos los tipos</flux:select.option>
                @foreach (MovementType::cases() as $case)
                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table :paginate="$movements">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Producto</flux:table.column>
            <flux:table.column>Almacén</flux:table.column>
            <flux:table.column>Tipo</flux:table.column>
            <flux:table.column align="end">Cantidad</flux:table.column>
            <flux:table.column align="end">Saldo</flux:table.column>
            <flux:table.column>Notas</flux:table.column>
            <flux:table.column>Usuario</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($movements as $m)
                <flux:table.row :key="$m->id">
                    <flux:table.cell>{{ $m->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:link :href="route('products.kardex', $m->product_id)" wire:navigate>{{ $m->product->name }}</flux:link>
                        <div class="font-mono text-xs text-zinc-500">{{ $m->product->sku }}</div>
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm">{{ $m->warehouse?->code ?? '—' }}</flux:badge></flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$m->type->color()">{{ $m->type->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums {{ $m->quantity > 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $m->stock_after }}</flux:table.cell>
                    <flux:table.cell class="max-w-xs truncate">
                        @if ($m->sale_id && auth()->user()->can('ventas.ver'))
                            <flux:link :href="route('sales.show', $m->sale_id)" wire:navigate>{{ $m->notes }}</flux:link>
                        @elseif ($m->purchase_order_id && auth()->user()->can('compras.ver'))
                            <flux:link :href="route('purchases.show', $m->purchase_order_id)" wire:navigate>{{ $m->notes }}</flux:link>
                        @else
                            {{ $m->notes ?? '—' }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $m->user?->name ?? 'Sistema' }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">Sin movimientos.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @can('inventario.gestionar')
    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">Registrar movimiento</flux:heading>

            <flux:select wire:model.live="warehouseId" label="Almacén">
                @foreach ($myWarehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:field>
                <flux:label>Producto</flux:label>
                <livewire:product-picker wire:model.live="productId" context="purchase" :warehouse-id="$warehouseId" :invalid="$errors->has('productId')" :key="'mov-picker-'.$pickerKey" />
                <flux:error name="productId" />
            </flux:field>

            <flux:radio.group wire:model.live="movementType" label="Tipo de movimiento" variant="segmented">
                <flux:radio value="entrada" label="Entrada" />
                <flux:radio value="salida" label="Salida" />
                <flux:radio value="ajuste" label="Ajuste" />
            </flux:radio.group>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="quantity" type="number" min="0"
                    :label="$movementType === 'ajuste' ? 'Conteo físico' : 'Cantidad'"
                    :description="$movementType === 'ajuste' && $selected ? 'Stock en sistema en este almacén: '.$selectedStock : null" />
                @if ($movementType === 'entrada' && auth()->user()->can('costos.ver'))
                    <flux:input wire:model="unitCost" type="number" step="0.01" min="0" label="Costo unitario"
                        :placeholder="$selected ? (string) $selected->cost : ''" description="Recalcula el costo promedio." />
                @endif
            </div>

            <flux:input wire:model="notes" label="Notas" placeholder="Ej. Compra a proveedor, merma, conteo mensual…" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Registrar</flux:button>
            </div>
        </form>
    </flux:modal>
    @endcan
</div>
