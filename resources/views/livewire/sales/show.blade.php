@php use App\Support\Money; use App\Enums\SaleStatus; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('sales.index')" wire:navigate>Ventas</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $sale->displayFolio() }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <x-page-header :title="$sale->displayFolio()" :subtitle="$sale->customer->name.' · '.$sale->issued_at->translatedFormat('j M Y')">
        <flux:badge :color="$sale->status->color()">{{ $sale->status->label() }}</flux:badge>
        @if ($sale->status === SaleStatus::Confirmada)
            <flux:badge :color="$sale->isOverdue() ? 'red' : $sale->paymentStatus()->color()">{{ $sale->isOverdue() ? 'Vencida' : $sale->paymentStatus()->label() }}</flux:badge>
        @endif
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    <div class="mb-6 flex flex-wrap gap-2">
        @if ($sale->isDraft())
            @can('ventas.gestionar')
            <flux:button icon="pencil-square" :href="route('sales.edit', $sale)" wire:navigate>Editar</flux:button>
            @endcan
            <flux:button icon="document-arrow-down" :href="route('sales.pdf', $sale)" target="_blank">Cotización PDF</flux:button>
            @can('ventas.gestionar')
            <flux:button variant="primary" icon="check" wire:click="confirm" wire:confirm="Se descontará el inventario y se asignará folio. ¿Confirmar venta?">Confirmar venta</flux:button>
            @endcan
        @endif

        @if ($sale->status === SaleStatus::Confirmada)
            @if ($sale->balance() > 0)
                @can('cobranza.gestionar')
                <flux:button variant="primary" icon="banknotes" wire:click="openPayment">Registrar pago</flux:button>
                @endcan
            @endif
            <flux:button icon="document-arrow-down" :href="route('sales.pdf', $sale)" target="_blank">PDF</flux:button>
            <flux:button icon="code-bracket" :href="route('sales.xml', $sale)">XML CFDI 4.0</flux:button>
            @can('devoluciones.gestionar')
                @if ($sale->hasReturnableItems())
                    <flux:button icon="arrow-uturn-left" :href="route('returns.create', $sale)" wire:navigate>Devolución</flux:button>
                @endif
            @endcan
        @endif

        @if ($sale->status !== SaleStatus::Cancelada)
            @can('ventas.gestionar')
            <flux:button icon="envelope" wire:click="sendByEmail" :disabled="! $sale->customer->email"
                :title="$sale->customer->email ? 'Enviar a '.$sale->customer->email : 'El cliente no tiene correo'">Enviar por correo</flux:button>
            @endcan
        @endif

        @if ($sale->status !== SaleStatus::Cancelada && (float) $sale->paid_total == 0 && $sale->creditNotes->isEmpty())
            @can('ventas.gestionar')
            <flux:button variant="ghost" icon="x-circle" class="ml-auto !text-red-600" wire:click="cancel"
                wire:confirm="{{ $sale->isDraft() ? '¿Cancelar este borrador?' : 'Se regresará el inventario. ¿Cancelar la venta?' }}">Cancelar venta</flux:button>
            @endcan
        @endif
    </div>

    @if ($sale->status === SaleStatus::Confirmada)
        <div class="-mt-3 mb-6 flex items-start gap-2 text-xs text-zinc-500">
            <flux:icon name="shield-check" class="mt-px size-4 shrink-0 text-emerald-600" />
            <span>El XML se sella con el CSD de pruebas del SAT y cumple el XSD oficial del CFDI 4.0. No está timbrado: para tener validez fiscal se envía a un PAC, que le asigna el folio fiscal (UUID).</span>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column align="end">Cant.</flux:table.column>
                    <flux:table.column align="end">P. unitario</flux:table.column>
                    <flux:table.column align="end">IVA</flux:table.column>
                    <flux:table.column align="end">Importe</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($sale->items as $item)
                        <flux:table.row :key="$item->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $item->description }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $item->product->sku }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ $item->quantity }}
                                @if ($item->returned_quantity > 0)
                                    <div class="text-xs text-amber-600">−{{ $item->returned_quantity }} devueltas</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ Money::format($item->unit_price) }}
                                @if ($item->list_price !== null && (float) $item->unit_price < (float) $item->list_price)
                                    <div class="text-xs text-zinc-400 line-through">{{ Money::format($item->list_price) }}</div>
                                @endif
                                @if ((float) $item->discount_percent > 0)
                                    <div class="text-xs text-emerald-600">−{{ rtrim(rtrim(number_format((float) $item->discount_percent, 2), '0'), '.') }}%</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($item->tax) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ Money::format($item->subtotal) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <div class="flex justify-end">
                <dl class="w-64 space-y-1 text-sm">
                    @if ((float) $sale->discount > 0)
                        <div class="flex justify-between"><dt class="text-zinc-500">Importe</dt><dd class="tabular-nums">{{ Money::format((float) $sale->subtotal + (float) $sale->discount) }}</dd></div>
                        <div class="flex justify-between text-emerald-600"><dt>Descuento</dt><dd class="tabular-nums">−{{ Money::format($sale->discount) }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-zinc-500">Subtotal</dt><dd class="tabular-nums">{{ Money::format($sale->subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">IVA</dt><dd class="tabular-nums">{{ Money::format($sale->tax) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-1 text-base font-semibold dark:border-zinc-700"><dt>Total</dt><dd class="tabular-nums">{{ Money::format($sale->total) }}</dd></div>
                    @if ($sale->status === SaleStatus::Confirmada)
                        <div class="flex justify-between text-emerald-600"><dt>Pagado</dt><dd class="tabular-nums">{{ Money::format($sale->paid_total) }}</dd></div>
                        @if ($sale->creditNotes->isNotEmpty())
                            <div class="flex justify-between text-amber-600"><dt>Notas de crédito</dt><dd class="tabular-nums">{{ Money::format($sale->credited_total) }}</dd></div>
                        @endif
                        <div class="flex justify-between font-semibold {{ $sale->balance() > 0 ? 'text-red-600' : '' }}"><dt>Saldo</dt><dd class="tabular-nums">{{ Money::format($sale->balance()) }}</dd></div>
                    @endif
                </dl>
            </div>

            @if ($sale->status === SaleStatus::Confirmada)
                <div>
                    <flux:heading class="mb-3">Pagos</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Fecha</flux:table.column>
                            <flux:table.column>Forma</flux:table.column>
                            <flux:table.column>Referencia</flux:table.column>
                            <flux:table.column align="end">Monto</flux:table.column>
                            @if ($sale->payment_method === 'PPD')
                                <flux:table.column align="end">Complemento</flux:table.column>
                            @endif
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($sale->payments as $payment)
                                <flux:table.row :key="$payment->id">
                                    <flux:table.cell>{{ $payment->paid_at->format('d/m/Y') }}</flux:table.cell>
                                    <flux:table.cell>{{ config('sat.formas_pago.'.$payment->payment_form) }}</flux:table.cell>
                                    <flux:table.cell>{{ $payment->reference ?? '—' }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ Money::format($payment->amount) }}</flux:table.cell>
                                    @if ($sale->payment_method === 'PPD')
                                        <flux:table.cell align="end">
                                            <flux:button size="xs" icon="code-bracket" :href="route('sales.rep', [$sale, $payment])" title="Complemento de pago 2.0">XML</flux:button>
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="5" class="py-6 text-center text-zinc-500">Sin pagos registrados.</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif

            @if ($sale->creditNotes->isNotEmpty())
                <div>
                    <flux:heading class="mb-3">Devoluciones y notas de crédito</flux:heading>
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Nota</flux:table.column>
                            <flux:table.column>Motivo</flux:table.column>
                            <flux:table.column>Productos</flux:table.column>
                            <flux:table.column align="end">Total</flux:table.column>
                            <flux:table.column align="end">Documentos</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($sale->creditNotes as $note)
                                <flux:table.row :key="'nc-'.$note->id">
                                    <flux:table.cell>
                                        <div class="font-medium">{{ $note->folio }}</div>
                                        <div class="text-xs text-zinc-500">{{ $note->issued_at->format('d/m/Y') }}</div>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $note->reasonLabel() }}</flux:table.cell>
                                    <flux:table.cell class="text-xs text-zinc-600 dark:text-zinc-400">
                                        @foreach ($note->items as $ni)
                                            <div>{{ $ni->quantity }} × {{ $ni->description }} @unless ($ni->restock)<flux:badge size="sm" color="red">merma</flux:badge>@endunless</div>
                                        @endforeach
                                    </flux:table.cell>
                                    <flux:table.cell align="end">
                                        <div class="tabular-nums font-medium">{{ Money::format($note->total) }}</div>
                                        @if ((float) $note->refunded_total > 0)
                                            <div class="text-xs text-amber-600">Reembolso {{ Money::format($note->refunded_total) }}</div>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end">
                                        <div class="flex justify-end gap-1">
                                            <flux:button size="xs" icon="document-arrow-down" :href="route('returns.pdf', $note)" target="_blank">PDF</flux:button>
                                            <flux:button size="xs" icon="code-bracket" :href="route('returns.xml', $note)">XML</flux:button>
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Cliente</flux:heading>
                <div class="font-medium">{{ $sale->customer->name }}</div>
                <dl class="mt-2 space-y-1 text-zinc-600 dark:text-zinc-400">
                    <div>RFC: <span class="font-mono">{{ $sale->customer->rfc }}</span></div>
                    <div>Régimen: {{ $sale->customer->tax_regime }} · {{ config('sat.regimenes.'.$sale->customer->tax_regime) }}</div>
                    <div>Uso CFDI: {{ $sale->customer->cfdi_use }} · {{ config('sat.usos_cfdi.'.$sale->customer->cfdi_use) }}</div>
                    <div>CP fiscal: {{ $sale->customer->zip_code }}</div>
                </dl>
            </div>
            <div class="rounded-xl border border-zinc-200/80 bg-white shadow-xs p-5 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading class="mb-3">Condiciones</flux:heading>
                <dl class="space-y-1 text-zinc-600 dark:text-zinc-400">
                    <div>Método: {{ $sale->payment_method }} · {{ config('sat.metodos_pago.'.$sale->payment_method) }}</div>
                    <div>Forma: {{ $sale->payment_form }} · {{ config('sat.formas_pago.'.$sale->payment_form) }}</div>
                    <div>Vence: {{ $sale->due_date->format('d/m/Y') }}</div>
                    <div>Almacén: {{ $sale->warehouse?->label() ?? '—' }}</div>
                    <div>Vendedor: {{ $sale->user?->name ?? '—' }}</div>
                    @if ($sale->confirmed_at)<div>Confirmada: {{ $sale->confirmed_at->format('d/m/Y H:i') }}</div>@endif
                    @if ($sale->cancelled_at)<div>Cancelada: {{ $sale->cancelled_at->format('d/m/Y H:i') }}</div>@endif
                </dl>
                @if ($sale->notes)
                    <flux:separator class="my-3" />
                    <p class="text-zinc-600 dark:text-zinc-400">{{ $sale->notes }}</p>
                @endif
            </div>
        </div>
    </div>

    <flux:modal wire:model.self="showPayment" class="w-full max-w-md">
        <form wire:submit="registerPayment" class="space-y-5">
            <div>
                <flux:heading size="lg">Registrar pago</flux:heading>
                <flux:subheading>Saldo pendiente: {{ Money::format($sale->balance()) }}</flux:subheading>
            </div>
            <flux:input wire:model="amount" type="number" step="0.01" min="0.01" label="Monto" icon="currency-dollar" />
            <flux:select wire:model.live="payment_form" label="Forma de pago">
                @foreach (config('sat.formas_pago') as $key => $label)
                    @if ($key !== '99')
                        <flux:select.option :value="$key">{{ $key }} · {{ $label }}</flux:select.option>
                    @endif
                @endforeach
            </flux:select>
            @php $bankAccounts = \App\Models\BankAccount::active()->orderBy('type')->get(); @endphp
            @if ($bankAccounts->isNotEmpty())
                <flux:select wire:model="bank_account_id" label="Entra a la cuenta">
                    @foreach ($bankAccounts as $ba)
                        <flux:select.option :value="$ba->id">{{ $ba->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:input wire:model="paid_at" type="date" label="Fecha de pago" />
            <flux:input wire:model="reference" label="Referencia" placeholder="Folio de transferencia, voucher…" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Registrar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
