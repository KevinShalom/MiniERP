@php use App\Support\Money; @endphp

<div>
    <flux:breadcrumbs class="mb-4">
        <flux:breadcrumbs.item :href="route('pos.index')" wire:navigate>Punto de venta</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>Corte de caja</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    @if ($session)
        <x-page-header title="Corte de caja" :subtitle="$session->folio.' · '.$session->warehouse->label().' · abierta '.$session->opened_at->format('d/m/Y H:i')">
            <flux:button icon="arrow-left" :href="route('pos.index')" wire:navigate>Volver a cobrar</flux:button>
        </x-page-header>

        <x-flash :success="$flashSuccess" :error="$flashError" />

        <div class="grid gap-6 lg:grid-cols-5">
            <div class="space-y-4 lg:col-span-3">
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-1">Cuenta el efectivo</flux:heading>
                    <flux:text class="mb-4 text-sm">Captura cuántas piezas hay de cada billete y moneda.</flux:text>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach (\App\Models\CashSession::DENOMINATIONS as $value)
                            <div class="flex items-center gap-2 rounded-lg border border-zinc-200 p-2 dark:border-zinc-700" wire:key="den-{{ $value }}">
                                <span @class(['w-16 shrink-0 rounded-md px-2 py-1 text-center text-sm font-semibold tabular-nums',
                                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' => (float) $value >= 20,
                                    'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300' => (float) $value < 20])>
                                    ${{ (float) $value < 1 ? '0.50' : number_format((float) $value) }}
                                </span>
                                <span class="text-zinc-400">×</span>
                                <input type="number" min="0" placeholder="0" wire:model.live.debounce.250ms="count.{{ $value }}"
                                    class="w-full rounded-md border-zinc-200 bg-transparent px-2 py-1 text-right text-sm tabular-nums dark:border-zinc-700" aria-label="Piezas de {{ $value }}">
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-3">Ventas del turno por forma de pago</flux:heading>
                    <dl class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                        @foreach ($summary['by_form'] as $form => $row)
                            <div class="flex justify-between py-2"><dt>{{ $row['label'] }} <span class="text-zinc-400">· {{ $row['count'] }}</span></dt><dd class="tabular-nums">{{ Money::format($row['total']) }}</dd></div>
                        @endforeach
                        <div class="flex justify-between py-2 font-semibold"><dt>Total vendido · {{ $summary['sales_count'] }} tickets, {{ $summary['items'] }} piezas</dt><dd class="tabular-nums">{{ Money::format($summary['sales_total']) }}</dd></div>
                    </dl>
                </div>
            </div>

            <div class="space-y-4 lg:col-span-2">
                <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:heading class="mb-3">Efectivo esperado</flux:heading>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-zinc-500">Fondo inicial</dt><dd class="tabular-nums">{{ Money::format($summary['opening']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">+ Ventas en efectivo</dt><dd class="tabular-nums">{{ Money::format($summary['cash_sales']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">+ Entradas</dt><dd class="tabular-nums">{{ Money::format($summary['entries']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">− Retiros</dt><dd class="tabular-nums">{{ Money::format($summary['withdrawals']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">− Reembolsos en efectivo</dt><dd class="tabular-nums">{{ Money::format($summary['refunds']) }}</dd></div>
                        <div class="flex justify-between border-t border-zinc-200 pt-2 text-base font-semibold dark:border-zinc-700"><dt>Debe haber</dt><dd class="tabular-nums">{{ Money::format($summary['expected_cash']) }}</dd></div>
                        <div class="flex justify-between text-base font-semibold"><dt>Contado</dt><dd class="tabular-nums">{{ Money::format($counted) }}</dd></div>
                    </dl>

                    <div @class(['mt-4 rounded-xl p-4 text-center',
                        'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' => $difference == 0,
                        'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200' => $difference > 0,
                        'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-200' => $difference < 0])>
                        <div class="text-sm font-medium">{{ $difference == 0 ? 'La caja cuadra' : ($difference > 0 ? 'Sobrante' : 'Faltante') }}</div>
                        <div class="text-3xl font-bold tabular-nums">{{ Money::format(abs($difference)) }}</div>
                    </div>

                    <div class="mt-4"><flux:textarea wire:model="notes" label="Observaciones" rows="2" placeholder="Ej. Faltante por cambio mal entregado" /></div>

                    <flux:button class="mt-4 w-full" variant="primary" icon="lock-closed" wire:click="close"
                        wire:confirm="Se cerrará la caja con {{ Money::format($counted) }} contados. ¿Continuar?">Cerrar caja</flux:button>
                </div>
            </div>
        </div>
    @endif
</div>
