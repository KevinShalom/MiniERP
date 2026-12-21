@php use App\Support\Money; $t = $this->totals; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('sales.index')" wire:navigate>Ventas</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $sale ? $sale->displayFolio() : 'Nueva' }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$sale ? 'Editar borrador' : 'Nueva venta'" subtitle="Guarda como borrador (cotización) o confirma para descontar inventario" />

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-4 rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 md:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="md:col-span-2">
                <flux:select wire:model.live="customer_id" label="Cliente">
                    <flux:select.option value="">Selecciona un cliente</flux:select.option>
                    @foreach ($customers as $c)
                        <flux:select.option :value="$c->id">{{ $c->name }} · {{ $c->rfc }}{{ $c->credit_days ? ' · '.$c->credit_days.' días' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:input type="date" wire:model="issued_at" label="Fecha" />
            <flux:select wire:model.live="warehouse_id" label="Surtir desde">
                @foreach ($warehouses as $w)
                    <flux:select.option :value="$w->id">{{ $w->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="payment_method" label="Método de pago">
                <flux:select.option value="PUE">PUE · Contado</flux:select.option>
                <flux:select.option value="PPD">PPD · Crédito / parcialidades</flux:select.option>
            </flux:select>
            <flux:select wire:model="payment_form" label="Forma de pago" :disabled="$payment_method === 'PPD'">
                @foreach (config('sat.formas_pago') as $key => $label)
                    <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="md:col-span-2">
                <flux:input wire:model="notes" label="Notas" placeholder="Opcional" />
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
                <flux:heading>Productos</flux:heading>
                <flux:button size="sm" icon="plus" wire:click="addItem">Agregar línea</flux:button>
            </div>

            <div class="hidden gap-3 border-b border-zinc-100 px-5 py-2 text-xs font-medium text-zinc-500 md:grid md:grid-cols-12 dark:border-zinc-800">
                <span class="md:col-span-5">Producto</span><span class="md:col-span-1">Cant.</span><span class="md:col-span-2">Precio s/IVA</span><span class="md:col-span-2">Desc. %</span><span class="text-right md:col-span-2">Importe</span>
            </div>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($items as $i => $item)
                    <div class="grid items-start gap-3 px-5 py-3 md:grid-cols-12" wire:key="item-{{ $item['uid'] }}">
                        <div class="md:col-span-5">
                            <livewire:product-picker wire:model.live="items.{{ $i }}.product_id" context="sale" :warehouse-id="$warehouse_id" :invalid="$errors->has('items.'.$i.'.product_id')" :key="'sale-picker-'.$item['uid']" />
                            @error("items.$i.product_id") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                            @if ($item['source'] ?? null)
                                <div class="mt-1 flex items-center gap-1 text-xs text-zinc-500">
                                    <flux:icon name="tag" variant="micro" /> {{ $item['source'] }}@if ($item['manual'] ?? false) · <span class="text-amber-600">precio capturado a mano</span>@endif
                                </div>
                            @endif
                            @if ($t['lines'][$i]['short'] ?? false)
                                <flux:text class="mt-1 text-xs !text-amber-600">En este almacén solo hay {{ $t['lines'][$i]['stock'] }}: traspasa mercancía o surte desde otro almacén.</flux:text>
                            @endif
                        </div>
                        <div class="md:col-span-1">
                            <flux:input type="number" min="1" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Cantidad" />
                            @error("items.$i.quantity") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <flux:input type="number" step="0.01" min="0" wire:model.live.debounce.400ms="items.{{ $i }}.unit_price" icon="currency-dollar" aria-label="Precio unitario"
                                :readonly="! auth()->user()->can('precios.gestionar')" :title="auth()->user()->can('precios.gestionar') ? null : 'Lo define la lista de precios del cliente'" />
                            @error("items.$i.unit_price") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <flux:input type="number" step="0.5" min="0" :max="auth()->user()->can('precios.gestionar') ? 100 : \App\Services\PriceResolver::maxDiscount()" wire:model.live.debounce.400ms="items.{{ $i }}.discount_percent" icon-trailing="percent-badge" aria-label="Descuento %" />
                            @error("items.$i.discount_percent") <flux:text class="mt-1 text-xs !text-red-600">{{ $message }}</flux:text> @enderror
                        </div>
                        <div class="flex items-center justify-end gap-2 md:col-span-2">
                            <span class="tabular-nums font-medium">{{ Money::format($t['lines'][$i]['subtotal'] ?? 0) }}</span>
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeItem({{ $i }})" aria-label="Quitar" />
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end border-t border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <dl class="w-64 space-y-1 text-sm">
                    @if ($t['discount'] > 0)
                        <div class="flex justify-between"><dt class="text-zinc-500">Importe</dt><dd class="tabular-nums">{{ Money::format($t['gross']) }}</dd></div>
                        <div class="flex justify-between text-emerald-600"><dt>Descuento</dt><dd class="tabular-nums">−{{ Money::format($t['discount']) }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal</dt><dd class="tabular-nums">{{ Money::format($t['subtotal']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">IVA</dt><dd class="tabular-nums">{{ Money::format($t['tax']) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($t['total']) }}</dd></div>
                </dl>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" :href="$sale ? route('sales.show', $sale) : route('sales.index')" wire:navigate>Cancelar</flux:button>
            <flux:button type="submit">Guardar borrador</flux:button>
            <flux:button variant="primary" wire:click="save(true)" wire:confirm="Al confirmar se descuenta el inventario y se asigna folio. ¿Continuar?">Guardar y confirmar</flux:button>
        </div>
    </form>
</div>
