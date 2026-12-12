@php use App\Support\Money; $t = $this->totals; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('purchases.index')" wire:navigate>Compras</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $order ? $order->displayFolio() : 'Nueva' }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$order ? 'Editar orden de compra' : 'Nueva orden de compra'" subtitle="El inventario cambia hasta que recibes la mercancía" />

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-4 rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 md:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="md:col-span-2">
                <flux:select wire:model.live="supplier_id" label="Proveedor">
                    <flux:select.option value="">Selecciona un proveedor</flux:select.option>
                    @foreach ($suppliers as $s)
                        <flux:select.option :value="$s->id">{{ $s->name }} · entrega en {{ $s->lead_time_days }} días</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input type="date" wire:model="expected_at" label="Fecha esperada" />
            <flux:select wire:model="warehouse_id" label="Recibir en">
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="md:col-span-4">
                <flux:input wire:model="notes" label="Notas" placeholder="Condiciones, referencia de cotización del proveedor…" />
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
                <flux:heading>Productos</flux:heading>
                <div class="flex gap-2">
                    <flux:button size="sm" icon="sparkles" wire:click="fillSuggested">Agregar productos con stock bajo</flux:button>
                    <flux:button size="sm" icon="plus" wire:click="addItem">Agregar línea</flux:button>
                </div>
            </div>

            <div class="hidden grid-cols-12 gap-3 px-5 pt-3 text-xs font-medium text-zinc-500 md:grid">
                <div class="col-span-6">Producto</div><div class="col-span-2">Cantidad</div><div class="col-span-2">Costo unitario</div><div class="col-span-2 text-right">Importe</div>
            </div>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($items as $i => $item)
                    <div class="grid items-start gap-3 px-5 py-3 md:grid-cols-12" wire:key="po-item-{{ $item['uid'] }}">
                        <div class="md:col-span-6">
                            <livewire:product-picker wire:model.live="items.{{ $i }}.product_id" context="purchase" :invalid="$errors->has('items.'.$i.'.product_id')" :key="'po-picker-'.$item['uid']" />
                            @error("items.$i.product_id") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <flux:input type="number" min="1" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Cantidad" />
                        </div>
                        <div class="md:col-span-2">
                            <flux:input type="number" step="0.01" min="0" wire:model.live.debounce.400ms="items.{{ $i }}.unit_cost" icon="currency-dollar" aria-label="Costo unitario" />
                        </div>
                        <div class="flex items-center justify-end gap-2 md:col-span-2">
                            <span class="tabular-nums font-medium">{{ Money::format($t['lines'][$i] ?? 0) }}</span>
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeItem({{ $i }})" aria-label="Quitar" />
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end border-t border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <dl class="w-64 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal</dt><dd class="tabular-nums">{{ Money::format($t['subtotal']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">IVA</dt><dd class="tabular-nums">{{ Money::format($t['tax']) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($t['total']) }}</dd></div>
                </dl>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" :href="$order ? route('purchases.show', $order) : route('purchases.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit">Guardar borrador</flux:button>
            <flux:button variant="primary" icon="paper-airplane" wire:click="save(true)">Guardar y enviar</flux:button>
        </div>
    </form>
</div>
