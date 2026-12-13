<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('transfers.index')" wire:navigate>Traspasos</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $transfer ? $transfer->displayFolio() : 'Nuevo' }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$transfer ? 'Editar traspaso' : 'Nuevo traspaso'" subtitle="Al enviarlo, la mercancía sale del origen; entra al destino cuando lo reciben" />

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid items-end gap-4 rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs md:grid-cols-[1fr_auto_1fr] dark:border-zinc-700 dark:bg-zinc-900">
            <flux:select wire:model.live="from_warehouse_id" label="Origen">
                @foreach ($originWarehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:icon name="arrow-long-right" class="mb-2 hidden size-6 text-zinc-400 md:block" />
            <flux:select wire:model.live="to_warehouse_id" label="Destino">
                <flux:select.option value="">Selecciona el destino</flux:select.option>
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="md:col-span-3"><flux:input wire:model="notes" label="Notas" placeholder="Chofer, unidad, motivo del traspaso…" /></div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
                <flux:heading>Productos</flux:heading>
                <div class="flex gap-2">
                    <flux:button size="sm" icon="sparkles" wire:click="fillLowStock">Reabastecer stock bajo del destino</flux:button>
                    <flux:button size="sm" icon="plus" wire:click="addItem">Agregar línea</flux:button>
                </div>
            </div>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($items as $i => $item)
                    @php $available = $this->originStock[(int) $item['product_id']] ?? 0; @endphp
                    <div class="grid items-start gap-3 px-5 py-3 md:grid-cols-12" wire:key="tr-item-{{ $item['uid'] }}">
                        <div class="md:col-span-8">
                            <livewire:product-picker wire:model.live="items.{{ $i }}.product_id" context="purchase" :warehouse-id="$from_warehouse_id" :invalid="$errors->has('items.'.$i.'.product_id')" :key="'tr-picker-'.$item['uid']" />
                            @error("items.$i.product_id") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                            @if ($item['product_id'] && (int) $item['quantity'] > $available)
                                <flux:text class="mt-1 text-xs !text-amber-600">En el origen solo hay {{ $available }}: no se podrá enviar.</flux:text>
                            @endif
                        </div>
                        <div class="md:col-span-3">
                            <flux:input type="number" min="1" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Cantidad" />
                        </div>
                        <div class="flex justify-end md:col-span-1">
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeItem({{ $i }})" aria-label="Quitar" />
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" :href="$transfer ? route('transfers.show', $transfer) : route('transfers.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit">Guardar borrador</flux:button>
            <flux:button variant="primary" icon="truck" wire:click="save(true)">Guardar y enviar</flux:button>
        </div>
    </form>
</div>
