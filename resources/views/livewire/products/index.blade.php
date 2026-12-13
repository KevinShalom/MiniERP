@php use App\Support\Money; @endphp

<div>
    <x-page-header title="Productos" subtitle="Catálogo con precios, claves SAT y existencias">
        @can('inventario.gestionar')
            <flux:button icon="arrow-down-tray" :href="route('reports.export', 'inventario')">Exportar inventario</flux:button>
        @endcan
        @can('productos.gestionar')
            <flux:button variant="primary" icon="plus" wire:click="create">Nuevo producto</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar por nombre o SKU" clearable />
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="categoryId">
                <flux:select.option value="">Todas las categorías</flux:select.option>
                @foreach ($categories as $category)
                    <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="warehouse">
                <flux:select.option value="">Todos los almacenes</flux:select.option>
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:checkbox wire:model.live="lowStock" label="Solo stock bajo" />
    </div>

    <flux:table :paginate="$products">
        <flux:table.columns>
            <flux:table.column>SKU</flux:table.column>
            <flux:table.column>Producto</flux:table.column>
            <flux:table.column>Categoría</flux:table.column>
            @can('costos.ver')<flux:table.column align="end">Costo</flux:table.column>@endcan
            <flux:table.column align="end">Precio</flux:table.column>
            <flux:table.column align="end">{{ $selectedWarehouse ? 'Stock en '.$selectedWarehouse->code : 'Stock total' }}</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($products as $product)
                <flux:table.row :key="$product->id">
                    <flux:table.cell class="font-mono text-xs">{{ $product->sku }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="font-medium text-zinc-900 dark:text-white">{{ $product->name }}</div>
                        <div class="text-xs text-zinc-500">SAT {{ $product->sat_product_key }} · {{ config('sat.unidades.'.$product->sat_unit_key) }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $product->category?->name ?? '—' }}</flux:table.cell>
                    @can('costos.ver')<flux:table.cell align="end" class="tabular-nums">{{ Money::format($product->cost) }}</flux:table.cell>@endcan
                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format($product->price) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($selectedWarehouse)
                            @php $ws = $product->stocks->firstWhere('warehouse_id', $selectedWarehouse->id); $qty = $ws?->stock ?? 0; @endphp
                            <flux:badge size="sm" :color="$qty == 0 ? 'red' : ($ws?->isLow() ? 'amber' : 'zinc')">{{ $qty }}</flux:badge>
                            @if ($ws?->location)<div class="mt-0.5 text-xs text-zinc-500">{{ $ws->location }}</div>@endif
                        @else
                            <flux:badge size="sm" :color="$product->stock == 0 ? 'red' : ($product->isLowStock() ? 'amber' : 'zinc')">{{ $product->stock }}</flux:badge>
                            <div class="mt-0.5 text-[11px] text-zinc-500">
                                {{ $product->stocks->where('stock', '>', 0)->sortBy(fn ($s) => $s->warehouse->code)->map(fn ($s) => $s->warehouse->code.' '.$s->stock)->join(' · ') ?: '—' }}
                            </div>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$product->is_active ? 'green' : 'zinc'">{{ $product->is_active ? 'Activo' : 'Inactivo' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom" />
                            <flux:menu>
                                <flux:menu.item icon="clipboard-document-list" :href="route('products.kardex', $product)" wire:navigate>Ver kardex</flux:menu.item>
                                @can('productos.gestionar')
                                    <flux:menu.item icon="pencil-square" wire:click="edit({{ $product->id }})">Editar</flux:menu.item>
                                    <flux:menu.item icon="power" wire:click="toggleActive({{ $product->id }})">{{ $product->is_active ? 'Desactivar' : 'Activar' }}</flux:menu.item>
                                @endcan
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8" class="py-10 text-center text-zinc-500">No hay productos con esos filtros.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal wire:model.self="showForm" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar producto' : 'Nuevo producto' }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="sku" label="SKU" placeholder="FER-001" />
                <flux:select wire:model="category_id" label="Categoría">
                    <flux:select.option value="">Sin categoría</flux:select.option>
                    @foreach ($categories as $category)
                        <flux:select.option :value="$category->id">{{ $category->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="sm:col-span-2">
                    <flux:input wire:model="name" label="Nombre" />
                </div>
                <div class="sm:col-span-2">
                    <flux:textarea wire:model="description" label="Descripción" rows="2" />
                </div>
                <flux:input wire:model="sat_product_key" label="Clave SAT producto/servicio" placeholder="27111700" maxlength="8" />
                <flux:select wire:model="sat_unit_key" label="Clave de unidad SAT">
                    @foreach (config('sat.unidades') as $key => $label)
                        <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                @can('costos.ver')
                <flux:input wire:model="cost" label="Costo" type="number" step="0.01" min="0" icon="currency-dollar" />
                @endcan
                <flux:input wire:model="price" label="Precio de venta (sin IVA)" type="number" step="0.01" min="0" icon="currency-dollar" />
                <flux:select wire:model="tax_rate" label="IVA">
                    <flux:select.option value="0.16">16%</flux:select.option>
                    <flux:select.option value="0.08">8% (frontera)</flux:select.option>
                    <flux:select.option value="0">0% / Exento</flux:select.option>
                </flux:select>
                <flux:input wire:model="min_stock" label="Stock mínimo" type="number" min="0" />
                @unless ($editingId)
                    <flux:input wire:model="initial_stock" label="Inventario inicial" type="number" min="0"
                        description="Se registra como entrada en el kardex." />
                    <flux:select wire:model="initial_warehouse_id" label="Almacén del inventario inicial">
                        @foreach ($myWarehouses as $w)
                            <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endunless
                <div class="flex items-end">
                    <flux:switch wire:model="is_active" label="Activo" />
                </div>
            </div>

            @if ($editingId)
                <flux:text class="text-xs">El stock no se edita aquí: usa Movimientos para entradas, salidas o ajustes y así queda registrado en el kardex.</flux:text>
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
