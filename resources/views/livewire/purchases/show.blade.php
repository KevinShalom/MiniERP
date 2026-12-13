@php use App\Support\Money; use App\Enums\PurchaseStatus; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('purchases.index')" wire:navigate>Compras</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $order->displayFolio() }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$order->displayFolio()" :subtitle="$order->supplier->name">
        <flux:badge :color="$order->status->color()">{{ $order->status->label() }}</flux:badge>
        @if ($order->isLate())
            <flux:badge color="red">Atrasada</flux:badge>
        @endif
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-6 flex flex-wrap gap-2">
        @if ($order->isDraft())
            @can('compras.gestionar')
            <flux:button icon="pencil-square" :href="route('purchases.edit', $order)" wire:navigate>Editar</flux:button>
            @endcan
            @can('compras.gestionar')
            <flux:button variant="primary" icon="paper-airplane" wire:click="place">Enviar al proveedor</flux:button>
            @endcan
        @endif
        @if ($order->status->canReceive())
            @can('compras.gestionar')
            <flux:button variant="primary" icon="inbox-arrow-down" wire:click="openReceive">Recibir mercancía</flux:button>
            @endcan
        @endif
        @if (! $order->isDraft() && $order->status !== PurchaseStatus::Cancelada)
            <flux:button icon="document-arrow-down" :href="route('purchases.pdf', $order)" target="_blank">PDF</flux:button>
        @endif
        @if (in_array($order->status, [PurchaseStatus::Borrador, PurchaseStatus::Ordenada], true))
            @can('compras.gestionar')
            <flux:button variant="ghost" icon="x-circle" class="ml-auto !text-red-600" wire:click="cancel" wire:confirm="¿Cancelar esta orden de compra?">Cancelar orden</flux:button>
            @endcan
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column align="end">Pedido</flux:table.column>
                    <flux:table.column align="end">Recibido</flux:table.column>
                    <flux:table.column align="end">Costo unit.</flux:table.column>
                    <flux:table.column align="end">Importe</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($order->items as $item)
                        <flux:table.row :key="$item->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $item->product->name }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $item->product->sku }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $item->quantity }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:badge size="sm" :color="$item->pending() === 0 ? 'green' : ($item->received_quantity > 0 ? 'amber' : 'zinc')">{{ $item->received_quantity }} / {{ $item->quantity }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($item->unit_cost) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($item->subtotal) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <div class="flex justify-end">
                <dl class="w-64 space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal</dt><dd class="tabular-nums">{{ Money::format($order->subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">IVA</dt><dd class="tabular-nums">{{ Money::format($order->tax) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($order->total) }}</dd></div>
                </dl>
            </div>

            @if ($order->movements->isNotEmpty())
                <div>
                    <flux:heading class="mb-3">Recepciones (entradas al kardex)</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Fecha</flux:table.column>
                            <flux:table.column>Producto</flux:table.column>
                            <flux:table.column align="end">Piezas</flux:table.column>
                            <flux:table.column align="end">Stock después</flux:table.column>
                            <flux:table.column>Recibió</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($order->movements->sortByDesc('id') as $m)
                                <flux:table.row :key="$m->id">
                                    <flux:table.cell>{{ $m->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                                    <flux:table.cell><flux:link :href="route('products.kardex', $m->product_id)" wire:navigate>{{ $m->product->name }}</flux:link></flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums text-emerald-600">+{{ $m->quantity }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ $m->stock_after }}</flux:table.cell>
                                    <flux:table.cell>{{ $m->user?->name ?? 'Sistema' }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </div>

        <div class="space-y-4">
            @if ((float) $order->payable_total > 0)
                @php $ps = $order->paymentStatus(); @endphp
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 text-sm shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="mb-3 flex items-center justify-between">
                        <flux:heading>Cuenta por pagar</flux:heading>
                        <flux:badge size="sm" :color="match ($ps) { 'pagada' => 'green', 'parcial' => 'amber', default => ($order->isPayableOverdue() ? 'red' : 'zinc') }">
                            {{ match ($ps) { 'pagada' => 'Pagada', 'parcial' => 'Pago parcial', default => ($order->isPayableOverdue() ? 'Vencida' : 'Pendiente') } }}
                        </flux:badge>
                    </div>
                    <dl class="space-y-1">
                        <div class="flex justify-between"><dt class="text-zinc-500">Recibido (con IVA)</dt><dd class="tabular-nums">{{ Money::format($order->payable_total) }}</dd></div>
                        <div class="flex justify-between text-emerald-600"><dt>Pagado</dt><dd class="tabular-nums">{{ Money::format($order->paid_total) }}</dd></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-1 font-semibold dark:border-zinc-700"><dt>Saldo</dt><dd class="tabular-nums">{{ Money::format($order->payableBalance()) }}</dd></div>
                        <div class="flex justify-between text-zinc-500"><dt>Vence</dt><dd @class(['text-red-600 font-medium' => $order->isPayableOverdue()])>{{ $order->due_date?->format('d/m/Y') ?? '—' }}</dd></div>
                        @if ($order->supplier_invoice)
                            <div class="flex justify-between text-zinc-500"><dt>Factura proveedor</dt><dd class="font-mono">{{ $order->supplier_invoice }}</dd></div>
                        @endif
                    </dl>
                    @if ($order->payments->isNotEmpty())
                        <ul class="mt-3 space-y-1 border-t border-zinc-100 pt-3 text-xs text-zinc-500 dark:border-zinc-800">
                            @foreach ($order->payments as $p)
                                <li class="flex justify-between gap-2">
                                    <span>{{ $p->paid_at->format('d/m/Y') }} · {{ config('sat.formas_pago.'.$p->payment_form) }}{{ $p->reference ? ' · '.$p->reference : '' }}</span>
                                    <span class="tabular-nums text-zinc-700 dark:text-zinc-300">{{ Money::format($p->amount) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @can('pagos.gestionar')
                        @if ($order->payableBalance() > 0)
                            <flux:button class="mt-4 w-full" variant="primary" icon="banknotes" wire:click="openSupplierPayment({{ $order->id }})">Registrar pago</flux:button>
                        @endif
                    @endcan
                </div>
            @endif
            <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Proveedor</flux:heading>
                <div class="font-medium">{{ $order->supplier->name }}</div>
                <dl class="mt-2 space-y-1 text-zinc-600 dark:text-zinc-400">
                    @if ($order->supplier->rfc)<div>RFC: <span class="font-mono">{{ $order->supplier->rfc }}</span></div>@endif
                    @if ($order->supplier->contact_name)<div>Contacto: {{ $order->supplier->contact_name }}</div>@endif
                    @if ($order->supplier->phone)<div>Tel: {{ $order->supplier->phone }}</div>@endif
                    <div>Crédito: {{ $order->supplier->payment_days ? $order->supplier->payment_days.' días' : 'Contado' }}</div>
                </dl>
            </div>
            <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Seguimiento</flux:heading>
                <dl class="space-y-1 text-zinc-600 dark:text-zinc-400">
                    <div>Ordenada: {{ $order->ordered_at?->format('d/m/Y') ?? '—' }}</div>
                    <div>Esperada: {{ $order->expected_at?->format('d/m/Y') ?? '—' }}</div>
                    <div>Se recibe en: {{ $order->warehouse?->label() ?? '—' }}</div>
                    @if ($order->received_at)<div>Recibida completa: {{ $order->received_at->format('d/m/Y H:i') }}</div>@endif
                    <div>Creó: {{ $order->user?->name ?? '—' }}</div>
                    <div class="pt-2">
                        <div class="mb-1 flex justify-between text-xs"><span>Avance de recepción</span><span>{{ $order->receivedPercent() }}%</span></div>
                        <div class="h-2 rounded-full bg-zinc-100 dark:bg-zinc-700"><div class="h-2 rounded-full bg-emerald-500" style="width: {{ $order->receivedPercent() }}%"></div></div>
                    </div>
                </dl>
                @if ($order->notes)
                    <flux:separator class="my-3" />
                    <p class="text-zinc-600 dark:text-zinc-400">{{ $order->notes }}</p>
                @endif
            </div>
        </div>
    </div>

    <flux:modal wire:model.self="showReceive" class="w-full max-w-xl">
        <form wire:submit="confirmReceive" class="space-y-5">
            <div>
                <flux:heading size="lg">Recibir mercancía</flux:heading>
                <flux:subheading>Captura lo que llegó. Si falta algo, la orden queda como recibida parcial.</flux:subheading>
            </div>
            <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                @foreach ($order->items as $item)
                    @continue($item->pending() === 0)
                    <div class="flex items-center gap-3 p-3" wire:key="rcv-{{ $item->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium">{{ $item->product->name }}</div>
                            <div class="text-xs text-zinc-500">Pendiente: {{ $item->pending() }} · {{ Money::format($item->unit_cost) }} c/u</div>
                        </div>
                        <div class="w-28"><flux:input type="number" min="0" :max="$item->pending()" wire:model="receive.{{ $item->id }}" aria-label="Piezas recibidas" /></div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Registrar entrada</flux:button>
            </div>
        </form>
    </flux:modal>

    @can('pagos.gestionar')
        @include('livewire.partials.supplier-payment-modal')
    @endcan
</div>
