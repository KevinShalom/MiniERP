@php use App\Support\Money; use App\Models\CreditNote; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('sales.index')" wire:navigate>Ventas</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('sales.show', $sale)" wire:navigate>{{ $sale->folio }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>Devolución</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header title="Devolución de mercancía" :subtitle="$sale->folio.' · '.$sale->customer->name.' · surtida desde '.$sale->warehouse?->code">
        <flux:button size="sm" icon="arrow-uturn-left" wire:click="returnAll">Devolver todo lo pendiente</flux:button>
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column align="end">Vendido</flux:table.column>
                    <flux:table.column align="end">Ya devuelto</flux:table.column>
                    <flux:table.column align="end">P. unitario</flux:table.column>
                    <flux:table.column class="w-28">Devolver</flux:table.column>
                    <flux:table.column>Destino</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($sale->items as $item)
                        <flux:table.row :key="'ret-'.$item->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $item->description }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $item->product->sku }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ $item->quantity }}</flux:table.cell>
                            <flux:table.cell align="end" class="text-zinc-500">{{ $item->returned_quantity ?: '—' }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($item->unit_price) }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($item->returnable() > 0)
                                    <flux:input type="number" size="sm" min="0" :max="$item->returnable()" wire:model.live.debounce.300ms="lines.{{ $item->id }}.quantity" aria-label="Piezas a devolver" />
                                @else
                                    <flux:badge size="sm" color="zinc">Devuelto</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                @if ($item->returnable() > 0)
                                    <flux:switch wire:model.live="lines.{{ $item->id }}.restock" :label="($lines[$item->id]['restock'] ?? true) ? 'Regresa a '.$sale->warehouse?->code : 'Merma'" />
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
            @error('lines.*.quantity') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="reason" label="Motivo">
                    @foreach (CreditNote::REASONS as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="notes" label="Notas" placeholder="Ej. Cliente regresó 2 piezas por medida equivocada" />
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Nota de crédito</flux:heading>
                <dl class="space-y-1">
                    <div class="flex justify-between"><dt class="text-zinc-500">Piezas</dt><dd>{{ $preview['pieces'] }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal</dt><dd class="tabular-nums">{{ Money::format($preview['subtotal']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">IVA</dt><dd class="tabular-nums">{{ Money::format($preview['tax']) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($preview['total']) }}</dd></div>
                </dl>

                <div class="mt-4 space-y-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                    <div class="flex justify-between"><span>Baja el saldo de la venta</span><span class="tabular-nums font-medium">{{ Money::format($preview['applied']) }}</span></div>
                    <div class="flex justify-between"><span>Se reembolsa al cliente</span><span @class(['tabular-nums font-medium', 'text-amber-600' => $preview['refunded'] > 0])>{{ Money::format($preview['refunded']) }}</span></div>
                    <flux:text class="text-xs">Saldo actual de la venta: {{ Money::format($sale->balance()) }}. Primero se descuenta del saldo y lo que sobre se devuelve.</flux:text>
                </div>

                @if ($preview['refunded'] > 0)
                    <div class="mt-4">
                        <flux:select wire:model="refund_form" label="¿Cómo se reembolsa?">
                            @foreach (\App\Services\ReturnService::REFUND_FORMS as $key)
                                <flux:select.option :value="$key">{{ $key }} · {{ config('sat.formas_pago.'.$key) }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                @endif

                <flux:button class="mt-5 w-full" variant="primary" icon="document-check" wire:click="save" :disabled="$preview['pieces'] === 0"
                    wire:confirm="Se emitirá la nota de crédito y lo marcado regresará al inventario. ¿Continuar?">Emitir nota de crédito</flux:button>
            </div>

            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100">
                Se genera un CFDI 4.0 de tipo <strong>E</strong> relacionado con la factura {{ $sale->folio }} (TipoRelacion 01), uso G02, sellado con el CSD de pruebas y validado contra el XSD del SAT.
            </div>
        </div>
    </div>
</div>
