@php use App\Support\Money; use App\Services\CashRegisterService; @endphp

<div x-data x-on:keydown.window.f2.prevent="$refs.search.focus()" x-on:keydown.window.f9.prevent="$wire.charge()">
    {{-- Barra del turno --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-white px-4 py-3 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
            <span class="flex items-center gap-2 font-semibold"><span class="size-2 animate-pulse rounded-full bg-emerald-500"></span>{{ $session->folio }}</span>
            <span class="text-zinc-500">{{ $session->warehouse->label() }}</span>
            <span class="text-zinc-500">Desde {{ $session->opened_at->format('H:i') }}</span>
            <span><span class="text-zinc-500">Ventas:</span> <strong>{{ $summary['sales_count'] }}</strong> · {{ Money::format($summary['sales_total']) }}</span>
            <span><span class="text-zinc-500">Efectivo en caja:</span> <strong class="tabular-nums">{{ Money::format($summary['expected_cash']) }}</strong></span>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" icon="arrow-down-tray" wire:click="openMovement('entrada')">Entrada</flux:button>
            <flux:button size="sm" icon="arrow-up-tray" wire:click="openMovement('retiro')">Retiro</flux:button>
            <flux:button size="sm" variant="primary" icon="calculator" :href="route('pos.close')" wire:navigate>Corte de caja</flux:button>
        </div>
    </div>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="grid gap-5 lg:grid-cols-12">
        {{-- Catálogo --}}
        <div class="lg:col-span-7">
            <form wire:submit="scan" class="mb-4">
                <flux:input x-ref="search" wire:model.live.debounce.250ms="search" icon="magnifying-glass" autofocus
                    placeholder="Escanea o escribe nombre / SKU y presiona Enter   (F2)" class="[&_input]:!h-12 [&_input]:!text-base" />
            </form>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                @forelse ($products as $p)
                    @php $stock = $p->stockIn($session->warehouse); $inCart = $cart[$p->id] ?? 0; @endphp
                    <button type="button" wire:click="add({{ $p->id }})" wire:key="tile-{{ $p->id }}" @disabled($stock <= 0)
                        @class(['group relative flex h-full flex-col rounded-xl border bg-white p-3 text-left shadow-xs transition dark:bg-zinc-900',
                            'border-sky-400 ring-2 ring-sky-400/40' => $inCart,
                            'border-zinc-200/80 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md dark:border-zinc-700' => ! $inCart && $stock > 0,
                            'cursor-not-allowed border-zinc-200/80 opacity-50 dark:border-zinc-700' => $stock <= 0])>
                        @if ($inCart)
                            <span class="absolute -right-2 -top-2 flex size-6 items-center justify-center rounded-full bg-sky-600 text-xs font-bold text-white shadow">{{ $inCart }}</span>
                        @endif
                        <span class="font-mono text-[11px] text-zinc-400">{{ $p->sku }}</span>
                        <span class="mt-0.5 line-clamp-2 text-sm font-medium leading-snug text-zinc-800 dark:text-zinc-100">{{ $p->name }}</span>
                        <span class="mt-auto flex items-end justify-between pt-3">
                            <span class="text-base font-semibold tabular-nums text-zinc-900 dark:text-white">{{ Money::format($p->priceWithTax()) }}</span>
                            <span @class(['text-[11px]', 'text-red-600' => $stock <= 0, 'text-amber-600' => $stock > 0 && $stock <= 3, 'text-zinc-400' => $stock > 3])>{{ $stock > 0 ? $stock.' disp.' : 'Agotado' }}</span>
                        </span>
                    </button>
                @empty
                    <div class="col-span-full rounded-xl border border-dashed border-zinc-300 p-10 text-center text-sm text-zinc-500 dark:border-zinc-700">Sin resultados para «{{ $search }}».</div>
                @endforelse
            </div>
            <flux:text class="mt-3 text-xs">{{ trim($search) === '' ? 'Más vendidos en '.$session->warehouse->code.'. ' : '' }}Precios con IVA. Atajos: F2 buscar · F9 cobrar.</flux:text>
        </div>

        {{-- Ticket --}}
        <div class="lg:col-span-5">
            <div class="sticky top-4 flex flex-col rounded-2xl border border-zinc-200/80 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-3 dark:border-zinc-800">
                    <flux:heading>Ticket</flux:heading>
                    @if ($lines->isNotEmpty())
                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="clearCart">Vaciar</flux:button>
                    @endif
                </div>

                <div class="max-h-[38vh] min-h-[8rem] divide-y divide-zinc-100 overflow-y-auto px-5 dark:divide-zinc-800">
                    @forelse ($lines as $id => $line)
                        <div class="flex items-center gap-3 py-2.5" wire:key="line-{{ $id }}">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">{{ $line['product']->name }}</div>
                                <div class="text-xs text-zinc-500 tabular-nums">{{ Money::format($line['unit']) }} c/u
                                    @if ($line['special'])<span class="text-emerald-600">· {{ $line['source'] }}</span>@endif
                                </div>
                            </div>
                            <div class="flex items-center rounded-lg border border-zinc-200 dark:border-zinc-700">
                                <button type="button" class="px-2 py-1 text-zinc-500 hover:text-zinc-900 dark:hover:text-white" wire:click="decrement({{ $id }})" aria-label="Menos">−</button>
                                <input type="number" min="0" value="{{ $line['qty'] }}" wire:change="setQuantity({{ $id }}, $event.target.value)"
                                    class="w-10 border-0 bg-transparent p-0 text-center text-sm tabular-nums focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none" aria-label="Cantidad">
                                <button type="button" class="px-2 py-1 text-zinc-500 hover:text-zinc-900 dark:hover:text-white" wire:click="add({{ $id }})" aria-label="Más">+</button>
                            </div>
                            <div class="w-20 text-right text-sm font-semibold tabular-nums">{{ Money::format($line['subtotal'] + $line['tax']) }}</div>
                        </div>
                    @empty
                        <div class="flex h-32 flex-col items-center justify-center gap-2 text-sm text-zinc-400">
                            <flux:icon name="shopping-bag" class="size-8" />
                            Toca un producto o escanea su código
                        </div>
                    @endforelse
                </div>

                <div class="space-y-4 border-t border-zinc-100 px-5 py-4 dark:border-zinc-800">
                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between text-zinc-500"><dt>Subtotal</dt><dd class="tabular-nums">{{ Money::format($subtotal) }}</dd></div>
                        <div class="flex justify-between text-zinc-500"><dt>IVA</dt><dd class="tabular-nums">{{ Money::format($tax) }}</dd></div>
                        <div class="flex items-baseline justify-between pt-1"><dt class="text-base font-semibold">Total</dt><dd class="text-3xl font-bold tabular-nums tracking-tight">{{ Money::format($total) }}</dd></div>
                    </dl>

                    <flux:select wire:model.live="customerId" size="sm" label="Cliente">
                        @foreach ($customers as $c)
                            <flux:select.option :value="$c->id">{{ $c->name }}{{ $c->rfc === \App\Models\Customer::RFC_PUBLICO_GENERAL ? '' : ' · '.$c->rfc }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <div class="grid grid-cols-4 gap-2">
                        @foreach (CashRegisterService::PAYMENT_FORMS as $form => $label)
                            <button type="button" wire:click="$set('paymentForm', '{{ $form }}')"
                                @class(['flex flex-col items-center gap-1 rounded-lg border px-1 py-2 text-[11px] font-medium transition',
                                    'border-sky-500 bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300' => $paymentForm === $form,
                                    'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300' => $paymentForm !== $form])>
                                <flux:icon :name="match ($form) { '01' => 'banknotes', '03' => 'arrows-right-left', default => 'credit-card' }" class="size-5" />
                                {{ str_replace('Tarjeta de ', 'T. ', $label) }}
                            </button>
                        @endforeach
                    </div>

                    @if ($paymentForm === '01')
                        <div>
                            <flux:input wire:model.live.debounce.200ms="received" type="number" step="0.01" min="0" label="Recibido" icon="banknotes" placeholder="0.00" />
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($quick as $amount)
                                    <flux:button size="xs" wire:click="$set('received', '{{ number_format($amount, 2, '.', '') }}')">{{ $loop->first ? 'Exacto' : Money::format($amount) }}</flux:button>
                                @endforeach
                            </div>
                            @if ($change !== null && $lines->isNotEmpty())
                                <div @class(['mt-3 flex items-baseline justify-between rounded-lg px-3 py-2', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' => $change >= 0, 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-200' => $change < 0])>
                                    <span class="text-sm font-medium">{{ $change >= 0 ? 'Cambio' : 'Falta' }}</span>
                                    <span class="text-2xl font-bold tabular-nums">{{ Money::format(abs($change)) }}</span>
                                </div>
                            @endif
                        </div>
                    @else
                        <flux:input wire:model="reference" size="sm" label="Referencia (opcional)" placeholder="Autorización de la terminal, folio SPEI…" />
                    @endif

                    @error('cart') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                    @error('received') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror

                    <flux:button variant="primary" class="h-12 w-full !text-base" icon="check-circle" wire:click="charge" :disabled="$lines->isEmpty()">
                        Cobrar {{ $lines->isNotEmpty() ? Money::format($total) : '' }} <span class="ml-1 text-xs opacity-70">F9</span>
                    </flux:button>
                </div>
            </div>
        </div>
    </div>

    {{-- Venta cobrada --}}
    <flux:modal wire:model.self="showReceipt" class="w-full max-w-sm">
        @if ($lastSale)
            <div class="space-y-5 text-center">
                <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-950/50"><flux:icon name="check" class="size-8" /></span>
                <div>
                    <flux:heading size="lg">Venta {{ $lastSale->folio }} cobrada</flux:heading>
                    <flux:subheading>{{ Money::format($lastSale->total) }} · {{ CashRegisterService::PAYMENT_FORMS[$lastSale->payment_form] ?? $lastSale->payment_form }}</flux:subheading>
                </div>
                @if ($lastSale->payment_form === '01')
                    <div class="rounded-xl bg-emerald-50 p-4 dark:bg-emerald-950/40">
                        <div class="text-sm text-emerald-700 dark:text-emerald-300">Entrega de cambio</div>
                        <div class="text-4xl font-bold tabular-nums text-emerald-800 dark:text-emerald-200">{{ Money::format($lastSale->pos_change) }}</div>
                        <div class="mt-1 text-xs text-emerald-700/80">Recibido {{ Money::format($lastSale->pos_received) }}</div>
                    </div>
                @endif
                <div class="grid grid-cols-2 gap-2">
                    <flux:button icon="printer" :href="route('pos.ticket', ['sale' => $lastSale, 'print' => 1])" target="_blank">Ticket</flux:button>
                    <flux:button variant="primary" icon="plus" wire:click="$set('showReceipt', false)" x-on:click="$nextTick(() => $refs.search?.focus())">Nueva venta</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Entrada / retiro de efectivo --}}
    <flux:modal wire:model.self="showMovement" class="w-full max-w-sm">
        <form wire:submit="saveMovement" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $movementType === 'retiro' ? 'Retiro de efectivo' : 'Entrada de efectivo' }}</flux:heading>
                <flux:subheading>{{ $movementType === 'retiro' ? 'Envío a banco, pago de un gasto o resguardo en caja fuerte.' : 'Cambio adicional que se agrega a la caja.' }}</flux:subheading>
            </div>
            <flux:input wire:model="movementAmount" type="number" step="0.01" min="0.01" label="Monto" icon="banknotes" />
            <flux:input wire:model="movementReason" label="Motivo" :placeholder="$movementType === 'retiro' ? 'Ej. Resguardo a caja fuerte' : 'Ej. Cambio en monedas'" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Registrar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
