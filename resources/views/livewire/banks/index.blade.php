@php use App\Support\Money; use App\Models\BankTransaction; @endphp

<div>
    <x-page-header title="Caja y bancos" :subtitle="'Saldo disponible '.Money::format($total).' en '.$accounts->count().' cuentas'">
        @can('bancos.gestionar')
            <flux:button icon="arrows-right-left" wire:click="openTransfer">Transferir</flux:button>
            <flux:button icon="arrow-down-left" wire:click="openMovement('ingreso')">Ingreso</flux:button>
            <flux:button variant="primary" icon="arrow-up-right" wire:click="openMovement('egreso')">Registrar gasto</flux:button>
        @endcan
    </x-page-header>

    <x-flash :success="$flashSuccess" :error="$flashError" />

    {{-- Cuentas --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($accounts as $a)
            <button type="button" wire:click="$set('account', '{{ $account == $a->id ? '' : $a->id }}')" wire:key="acc-{{ $a->id }}"
                @class(['rounded-xl border bg-white p-4 text-left shadow-xs transition dark:bg-zinc-900', 'border-sky-400 ring-1 ring-sky-400' => $account == $a->id, 'border-zinc-200/80 hover:border-zinc-300 dark:border-zinc-700' => $account != $a->id])>
                <div class="flex items-center gap-3">
                    <span @class(['flex size-9 items-center justify-center rounded-lg', 'bg-sky-50 text-sky-600 dark:bg-sky-950/50' => $a->type === 'banco', 'bg-amber-50 text-amber-600 dark:bg-amber-950/50' => $a->type === 'caja'])>
                        <flux:icon :name="$a->type === 'banco' ? 'building-library' : 'banknotes'" class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-medium">{{ $a->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $a->type === 'banco' ? ($a->bank ?? 'Banco').($a->last4 ? ' ••'.$a->last4 : '') : 'Efectivo en tienda' }}</div>
                    </div>
                </div>
                <div class="mt-3 text-2xl font-semibold tabular-nums tracking-tight">{{ Money::format($balances[$a->id]) }}</div>
                <div class="mt-1 text-xs text-zinc-500">{{ ($pending[$a->id] ?? 0) ? ($pending[$a->id]).' movimientos sin conciliar' : 'Todo conciliado' }}</div>
            </button>
        @endforeach
        @can('bancos.gestionar')
            <button type="button" wire:click="openAccount" class="flex min-h-32 flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-zinc-300 text-sm text-zinc-500 hover:border-sky-400 hover:text-sky-600 dark:border-zinc-700">
                <flux:icon name="plus" class="size-5" /> Nueva cuenta
            </button>
        @endcan
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        {{-- Flujo de efectivo --}}
        <div class="rounded-xl border border-zinc-200/80 bg-white p-5 shadow-xs lg:col-span-2 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between">
                <flux:heading>Flujo de efectivo (6 meses)</flux:heading>
                <div class="flex gap-3 text-xs text-zinc-500">
                    <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-emerald-500"></span>Entradas</span>
                    <span class="flex items-center gap-1"><span class="size-2 rounded-sm bg-rose-500"></span>Salidas</span>
                </div>
            </div>
            @php $max = max($flow->max('income') ?? 0, $flow->max('expense') ?? 0, 1); @endphp
            <div class="mt-4 flex h-44 items-end gap-3">
                @foreach ($flow as $m)
                    <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" title="{{ $m['label'] }} · neto {{ Money::format($m['net']) }}">
                        <div class="flex h-full w-full items-end justify-center gap-1">
                            <div class="w-1/2 max-w-6 rounded-t bg-emerald-500" style="height: {{ max($m['income'] / $max * 100, 1) }}%"></div>
                            <div class="w-1/2 max-w-6 rounded-t bg-rose-500" style="height: {{ max($m['expense'] / $max * 100, 1) }}%"></div>
                        </div>
                        <span class="text-[11px] text-zinc-500">{{ $m['label'] }}</span>
                        <span @class(['text-[11px] font-medium tabular-nums', 'text-emerald-600' => $m['net'] >= 0, 'text-rose-600' => $m['net'] < 0])>{{ $m['net'] >= 0 ? '+' : '−' }}{{ Money::format(abs($m['net'])) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="space-y-4">
            <x-stat-card label="Entradas del mes" :value="Money::format($month['income'] ?? 0)" icon="arrow-down-left" tone="green" hint="Cobros, cortes de caja y otros ingresos" />
            <x-stat-card label="Salidas del mes" :value="Money::format($month['expense'] ?? 0)" icon="arrow-up-right" tone="red" hint="Proveedores, nómina, renta y gastos" />
        </div>
    </div>

    {{-- Movimientos --}}
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Concepto o referencia" size="sm" /></div>
        <div class="w-full sm:w-56">
            <flux:select wire:model.live="category" size="sm">
                <flux:select.option value="">Todas las categorías</flux:select.option>
                @foreach (BankTransaction::CATEGORIES as $key => [$label])
                    <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:switch wire:model.live="unreconciled" label="Solo sin conciliar" />
        @if ($account)
            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="$set('account', '')">Ver todas las cuentas</flux:button>
        @endif
    </div>

    <flux:table :paginate="$transactions">
        <flux:table.columns>
            <flux:table.column>Fecha</flux:table.column>
            <flux:table.column>Concepto</flux:table.column>
            <flux:table.column>Categoría</flux:table.column>
            <flux:table.column>Cuenta</flux:table.column>
            <flux:table.column align="end">Entrada</flux:table.column>
            <flux:table.column align="end">Salida</flux:table.column>
            <flux:table.column align="center">Conciliado</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($transactions as $tx)
                @php $link = $links($tx); @endphp
                <flux:table.row :key="'tx-'.$tx->id">
                    <flux:table.cell class="whitespace-nowrap">{{ $tx->date->format('d/m/Y') }}</flux:table.cell>
                    <flux:table.cell class="max-w-[20rem]">
                        <div class="truncate">{{ $tx->concept }}</div>
                        <div class="text-xs text-zinc-500">
                            @if ($link)<flux:link :href="$link[0]" wire:navigate>{{ $link[1] }}</flux:link>@endif
                            {{ $tx->reference }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$tx->category === 'transferencia' ? 'zinc' : ($tx->type === 'ingreso' ? 'emerald' : 'rose')">{{ $tx->categoryLabel() }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="text-sm text-zinc-600 dark:text-zinc-400">{{ $tx->account->label() }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums text-emerald-600">{{ $tx->type === 'ingreso' ? Money::format($tx->amount) : '' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums text-rose-600">{{ $tx->type === 'egreso' ? Money::format($tx->amount) : '' }}</flux:table.cell>
                    <flux:table.cell align="center">
                        @can('bancos.gestionar')
                            <button type="button" wire:click="toggleReconciled({{ $tx->id }})" aria-label="Conciliar"
                                @class(['inline-flex size-6 items-center justify-center rounded-full border transition', 'border-emerald-500 bg-emerald-500 text-white' => $tx->reconciled_at, 'border-zinc-300 text-transparent hover:border-emerald-400 dark:border-zinc-600' => ! $tx->reconciled_at])>
                                <flux:icon name="check" variant="micro" />
                            </button>
                        @else
                            @if ($tx->reconciled_at)<flux:icon name="check-circle" variant="solid" class="mx-auto size-5 text-emerald-500" />@endif
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="7" class="py-10 text-center text-zinc-500">No hay movimientos con esos filtros.</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
    <flux:text class="mt-2 text-xs">Los cobros, pagos a proveedores, reembolsos y cortes de caja se registran solos. Conciliar = confirmar que el movimiento aparece en el estado de cuenta del banco.</flux:text>

    @can('bancos.gestionar')
        <flux:modal wire:model.self="showMovement" class="w-full max-w-md">
            <form wire:submit="saveMovement" class="space-y-5">
                <flux:heading size="lg">{{ $mvType === 'ingreso' ? 'Registrar ingreso' : 'Registrar gasto' }}</flux:heading>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="mvAccount" label="Cuenta">
                        @foreach ($accounts as $a)
                            <flux:select.option :value="$a->id">{{ $a->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="mvCategory" label="Categoría">
                        @foreach (BankTransaction::MANUAL as $key)
                            @php [$label, $kind] = BankTransaction::CATEGORIES[$key]; @endphp
                            @if ($kind === null || $kind === $mvType)
                                <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                            @endif
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="mvAmount" type="number" step="0.01" min="0.01" label="Monto" icon="currency-dollar" />
                    <flux:input wire:model="mvDate" type="date" label="Fecha" />
                </div>
                <flux:input wire:model="mvConcept" label="Concepto" :placeholder="$mvType === 'ingreso' ? 'Ej. Venta de chatarra' : 'Ej. Renta de diciembre'" />
                <flux:input wire:model="mvReference" label="Referencia (opcional)" placeholder="Folio SPEI, factura del gasto…" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal wire:model.self="showTransfer" class="w-full max-w-md">
            <form wire:submit="saveTransfer" class="space-y-5">
                <div>
                    <flux:heading size="lg">Transferir entre cuentas</flux:heading>
                    <flux:subheading>Por ejemplo, depositar el efectivo de la caja general al banco.</flux:subheading>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="trFrom" label="De">
                        @foreach ($accounts as $a)
                            <flux:select.option :value="$a->id">{{ $a->label() }} ({{ Money::format($balances[$a->id]) }})</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="trTo" label="A">
                        @foreach ($accounts as $a)
                            <flux:select.option :value="$a->id">{{ $a->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="trAmount" type="number" step="0.01" min="0.01" label="Monto" icon="currency-dollar" />
                    <flux:input wire:model="trDate" type="date" label="Fecha" />
                </div>
                @error('trTo') <flux:text class="text-sm !text-red-600">{{ $message }}</flux:text> @enderror
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Transferir</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal wire:model.self="showAccount" class="w-full max-w-md">
            <form wire:submit="saveAccount" class="space-y-5">
                <flux:heading size="lg">Nueva cuenta</flux:heading>
                <flux:radio.group wire:model.live="acType" variant="segmented">
                    <flux:radio value="banco" label="Cuenta bancaria" />
                    <flux:radio value="caja" label="Caja / efectivo" />
                </flux:radio.group>
                <flux:input wire:model="acName" label="Nombre" placeholder="Ej. Cuenta de cheques" />
                @if ($acType === 'banco')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="acBank" label="Banco" placeholder="BBVA, Banorte…" />
                        <flux:input wire:model="acLast4" label="Últimos 4 dígitos" maxlength="4" description="No se guarda la cuenta completa." />
                    </div>
                @endif
                <flux:input wire:model="acOpening" type="number" step="0.01" min="0" label="Saldo inicial" icon="currency-dollar" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Crear cuenta</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
